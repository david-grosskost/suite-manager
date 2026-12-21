<?php

namespace App\Actions\Clients\Move;

use App\Models\Server;
use App\Support\Clients\ClientRow;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

/**
 * What « Modifier l'emplacement sur les serveurs » offers for a client: the
 * « Production » servers that answer (with the standby server each one has),
 * the « Préproduction » ones when the client has a staging, and where it is
 * now. A server that is silent is not offered, but the current one always is.
 */
final class ListMoveOptions
{
    /**
     * @return array{
     *     slug: string,
     *     production: list<array{id: int, name: string, standby: string|null}>,
     *     staging: list<array{id: int, name: string}>|null,
     *     current: array{production_id: int|null, production_host: string|null, staging_id: int|null, staging_host: string|null},
     * }
     */
    public function handle(ClientRow $row): array
    {
        $production = $this->servers('hosts_production', $row->server)->load('standbyServer');

        return [
            'slug' => $row->client->slug(),
            'production' => array_values($production->map(fn (Server $server): array => [
                'id' => $server->id,
                'name' => $server->name,
                'standby' => $server->standbyServer?->name,
            ])->all()),
            'staging' => $row->client->stagingDeployHost === null ? null : array_values($this->servers('hosts_staging', $row->stagingServer)
                ->map(fn (Server $server): array => ['id' => $server->id, 'name' => $server->name])
                ->all()),
            'current' => [
                'production_id' => $row->server?->id,
                'production_host' => $row->client->deployHost,
                'staging_id' => $row->stagingServer?->id,
                'staging_host' => $row->client->stagingDeployHost,
            ],
        ];
    }

    /**
     * @return Collection<int, Server>
     */
    private function servers(string $role, ?Server $current): Collection
    {
        return Server::query()
            ->where(fn (Builder $query) => $query
                ->where($role, true)
                ->where(fn (Builder $answers) => $answers->whereNull('reachable')->orWhere('reachable', true)))
            ->when($current !== null, fn (Builder $query) => $query->orWhereKey($current?->id))
            ->orderBy('name')
            ->get();
    }
}
