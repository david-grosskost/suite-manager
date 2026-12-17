<?php

namespace App\Actions\Clients;

use App\Models\Server;
use App\Support\Clients\ClientRow;
use App\Support\Clients\ClientState;
use Illuminate\Support\Collection;

/**
 * One page of the clients list. The clients come from GitHub (ReadClients,
 * cached), not from the database: they are matched with the recorded servers
 * by address (DEPLOY_HOST, or an IP address it resolves to, = Server.host),
 * then searched, sorted and paged here.
 */
final class ListClients
{
    public function __construct(private readonly ReadClients $readClients) {}

    /**
     * Each search word must be found in the client, its address, its server's
     * name or address, or its versions. Orderings use the fields of
     * ClientListRequest: name, deployed_at, released_at.
     *
     * @param  list<string>  $searchWords
     * @param  list<array{column: string, direction: 'asc'|'desc'}>  $orderings
     * @return array{total: int, filtered: int, clients: list<ClientRow>}
     */
    public function handle(array $searchWords, array $orderings, int $offset, int $limit): array
    {
        $rows = $this->withServers($this->readClients->handle());
        $total = $rows->count();

        foreach ($searchWords as $word) {
            $rows = $rows->filter(fn (ClientRow $row): bool => $this->matches($row, $word));
        }

        $sorted = $rows->sort(fn (ClientRow $a, ClientRow $b): int => $this->compare($a, $b, $orderings))->values();

        return [
            'total' => $total,
            'filtered' => $sorted->count(),
            'clients' => array_values($sorted->slice($offset, $limit)->all()),
        ];
    }

    /**
     * @param  list<ClientState>  $clients
     * @return Collection<int, ClientRow>
     */
    private function withServers(array $clients): Collection
    {
        $hosts = [];
        foreach ($clients as $client) {
            array_push($hosts, ...array_filter([$client->deployHost, ...$client->deployAddresses]));
        }

        $servers = Server::query()->whereIn('host', array_values(array_unique($hosts)))->get()
            ->keyBy(fn (Server $server): string => mb_strtolower($server->host));

        return collect($clients)->map(fn (ClientState $client): ClientRow => new ClientRow($client, $this->serverOf($client, $servers)));
    }

    /**
     * The server recorded under DEPLOY_HOST, else under one of its addresses.
     *
     * @param  Collection<string, Server>  $servers
     */
    private function serverOf(ClientState $client, Collection $servers): ?Server
    {
        foreach (array_filter([$client->deployHost, ...$client->deployAddresses]) as $host) {
            $server = $servers->get(mb_strtolower($host));

            if ($server !== null) {
                return $server;
            }
        }

        return null;
    }

    private function matches(ClientRow $row, string $word): bool
    {
        $haystack = implode(' ', array_filter([
            $row->client->slug(),
            $row->client->appHost,
            $row->client->deployHost,
            $row->server?->name,
            $row->client->deployedVersion,
            $row->client->latestRelease,
        ]));

        return mb_stripos($haystack, $word) !== false;
    }

    /**
     * @param  list<array{column: string, direction: 'asc'|'desc'}>  $orderings
     */
    private function compare(ClientRow $a, ClientRow $b, array $orderings): int
    {
        foreach ($orderings as $ordering) {
            $result = $this->value($a, $ordering['column']) <=> $this->value($b, $ordering['column']);

            if ($result !== 0) {
                return $ordering['direction'] === 'desc' ? -$result : $result;
            }
        }

        return strcmp($a->client->repository, $b->client->repository);
    }

    /**
     * The value a column sorts on; null (never deployed, no release) comes first.
     */
    private function value(ClientRow $row, string $column): ?string
    {
        return match ($column) {
            'deployed_at' => $row->client->deployedAt?->toIso8601String(),
            'released_at' => $row->client->releasedAt?->toIso8601String(),
            default => $row->client->slug(),
        };
    }
}
