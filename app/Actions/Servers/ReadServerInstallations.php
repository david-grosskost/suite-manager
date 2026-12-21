<?php

namespace App\Actions\Servers;

use App\Actions\Clients\ReadClients;
use App\Models\Client;
use App\Models\Demo;
use App\Models\Server;
use App\Support\Clients\ClientRefresh;
use App\Support\Clients\ClientRow;
use App\Support\Clients\ClientServers;
use App\Support\GitHub\GitHubFailure;
use App\Support\Servers\Installation;
use App\Support\Servers\ServerInstallations;
use Illuminate\Container\Attributes\Config;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Throwable;

/**
 * What is installed on each server:
 * - its demos, whatever their state;
 * - the stagings of the clients created by the suite-manager (staging_server_id);
 * - the productions: the clients GitHub deploys there (DEPLOY_HOST, matched by
 *   name or IP address like the clients list), and the clients being created
 *   for it (production_server_id), once each.
 * The clients are their snapshots (ReadClients, as last read in GitHub): when
 * they were never read, or one of them could not be, each server says so,
 * and none can be deleted.
 */
final class ReadServerInstallations
{
    public function __construct(
        private readonly ReadClients $readClients,
        private readonly ClientServers $clientServers,
        private readonly ClientRefresh $refresh,
        #[Config('demos.domain')] private readonly string $domain,
    ) {}

    /**
     * @param  Collection<int, Server>  $servers
     * @return array<int, ServerInstallations> by server id
     */
    public function handle(Collection $servers): array
    {
        $ids = $servers->pluck('id')->all();
        [$rows, $unreadable] = $this->githubClients();

        $demos = Demo::query()->whereIn('server_id', $ids)->orderBy('client_name')->get();
        $clients = Client::query()->where(fn (Builder $query) => $query->whereIn('staging_server_id', $ids)->orWhereIn('production_server_id', $ids))
            ->orderBy('name')->get();

        $installations = [];

        foreach ($servers as $server) {
            $installations[$server->id] = new ServerInstallations(
                demos: array_values($demos->where('server_id', $server->id)->map($this->demo(...))->all()),
                stagings: array_values($clients->where('staging_server_id', $server->id)->map($this->staging(...))->all()),
                productions: $this->productions($server, $rows, $clients),
                clientsUnreadable: $unreadable,
            );
        }

        return $installations;
    }

    /**
     * The clients read in GitHub with their server, and why some could not be read.
     *
     * @return array{0: Collection<int, ClientRow>, 1: string|null}
     */
    private function githubClients(): array
    {
        try {
            $rows = $this->clientServers->rows($this->readClients->handle());
        } catch (Throwable $exception) {
            /** @var Collection<int, ClientRow> $none */
            $none = collect();

            return [$none, GitHubFailure::reason($exception)];
        }

        if ($this->refresh->refreshedAt() === null) {
            return [$rows, __('servers.installations.never_read')];
        }

        $failed = $rows->first(fn (ClientRow $row): bool => $row->client->error !== null);

        return [$rows, $failed !== null ? "{$failed->client->repository} : {$failed->client->error}" : null];
    }

    /**
     * @param  Collection<int, ClientRow>  $rows
     * @param  Collection<int, Client>  $clients
     * @return list<Installation>
     */
    private function productions(Server $server, Collection $rows, Collection $clients): array
    {
        $productions = [];

        foreach ($rows as $row) {
            if ($row->server?->id === $server->id) {
                $productions[$row->client->repository] = new Installation(
                    name: $row->name(),
                    url: $row->client->productionUrl() ?? '',
                    state: $row->client->deployedVersion ?? __('servers.installations.never_deployed'),
                    href: route('clients.show', $row->client->slug()),
                );
            }
        }

        foreach ($clients->where('production_server_id', $server->id) as $client) {
            $productions[$client->repository] ??= new Installation(
                name: $client->name,
                url: "https://{$client->slug}.{$this->domain}",
                state: $this->clientState($client),
                href: route('clients.show', $client->slug),
            );
        }

        return array_values($productions);
    }

    private function demo(Demo $demo): Installation
    {
        return new Installation(
            name: $demo->client_name,
            url: "https://{$demo->host()}",
            state: __("demos.status.{$demo->status->value}"),
            href: route('demos.show', $demo),
        );
    }

    private function staging(Client $client): Installation
    {
        return new Installation(
            name: $client->name,
            url: "https://staging-{$client->slug}.{$this->domain}",
            state: $this->clientState($client),
            href: route('clients.show', $client->slug),
        );
    }

    private function clientState(Client $client): string
    {
        return $client->isInCreation()
            ? __('servers.installations.in_creation', ['step' => $client->step->label()])
            : __('servers.installations.created');
    }
}
