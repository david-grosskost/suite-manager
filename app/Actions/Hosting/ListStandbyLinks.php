<?php

namespace App\Actions\Hosting;

use App\Actions\Clients\ReadClients;
use App\Actions\Monitoring\ReadBackups;
use App\Models\Server;
use App\Support\Clients\ClientRow;
use App\Support\Clients\ClientServers;
use App\Support\Hosting\StandbyLink;

/**
 * Which server takes over the productions of which other one: a link per
 * server that hosts productions (or may, or for which a standby server was
 * chosen). The database only: never a request to GitHub, to Grafana or to a
 * server.
 */
final class ListStandbyLinks
{
    public function __construct(
        private readonly ReadClients $readClients,
        private readonly ClientServers $clientServers,
        private readonly ReadBackups $readBackups,
    ) {}

    /**
     * @return list<StandbyLink>
     */
    public function handle(): array
    {
        $rows = $this->clientServers->rows($this->readClients->handle());
        $backups = $this->readBackups->handle();
        $links = [];

        foreach (Server::query()->with('standbyServer')->orderBy('name')->get() as $server) {
            $productions = $rows->filter(fn (ClientRow $row): bool => $row->server?->id === $server->id)->values();

            if ($server->hosts_production || $server->standby_server_id !== null || $productions->isNotEmpty()) {
                $links[] = new StandbyLink($server, $backups->standbyUse($server->host, $server->standbyServer?->host), $productions);
            }
        }

        return $links;
    }
}
