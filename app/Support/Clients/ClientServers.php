<?php

namespace App\Support\Clients;

use App\Models\Client;
use App\Models\Server;
use Illuminate\Support\Collection;

/**
 * Matches clients with the recorded servers: the server recorded under
 * DEPLOY_HOST, else under one of the addresses it resolved to; the same for
 * the staging. Reads the database only.
 */
final class ClientServers
{
    /**
     * @param  list<ClientState>  $clients
     * @return Collection<int, ClientRow>
     */
    public function rows(array $clients): Collection
    {
        $hosts = [];
        foreach ($clients as $client) {
            array_push($hosts, ...array_filter([$client->deployHost, ...$client->deployAddresses, $client->stagingDeployHost, ...$client->stagingDeployAddresses]));
        }

        $servers = Server::query()->with('standbyServer')->whereIn('host', array_values(array_unique($hosts)))->get()
            ->keyBy(fn (Server $server): string => mb_strtolower($server->host));

        $names = Client::query()->pluck('name', 'repository');

        return collect($clients)->map(fn (ClientState $client): ClientRow => new ClientRow(
            $client,
            $this->serverOf([$client->deployHost, ...$client->deployAddresses], $servers),
            recordedName: is_string($names[$client->repository] ?? null) ? $names[$client->repository] : null,
            stagingServer: $this->serverOf([$client->stagingDeployHost, ...$client->stagingDeployAddresses], $servers),
        ));
    }

    public function row(ClientState $client): ClientRow
    {
        /** @var ClientRow */
        return $this->rows([$client])->first();
    }

    /**
     * The server recorded under the first of these hosts that has one.
     *
     * @param  list<string|null>  $hosts  DEPLOY_HOST, then the addresses it resolved to
     * @param  Collection<string, Server>  $servers
     */
    private function serverOf(array $hosts, Collection $servers): ?Server
    {
        foreach (array_filter($hosts) as $host) {
            $server = $servers->get(mb_strtolower($host));

            if ($server !== null) {
                return $server;
            }
        }

        return null;
    }
}
