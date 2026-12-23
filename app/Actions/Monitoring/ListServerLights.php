<?php

namespace App\Actions\Monitoring;

use App\Models\MonitoredServer;
use App\Models\Server;
use App\Support\Monitoring\MonitoringBoard;
use App\Support\Monitoring\ServerLight;

/**
 * The light of every server: the recorded ones, then those only Grafana
 * knows. A recorded server that is not watched is there too, « inconnu ».
 */
final class ListServerLights
{
    /**
     * @return list<ServerLight>
     */
    public function handle(MonitoringBoard $board): array
    {
        $servers = Server::query()->orderBy('name')->get();
        $recorded = $servers->map(fn (Server $server): string => mb_strtolower($server->host))->all();

        return [
            ...$servers->map(fn (Server $server): ServerLight => $board->server($server)),
            ...$board->servers
                ->reject(fn (MonitoredServer $monitored): bool => in_array(mb_strtolower($monitored->host), $recorded, true))
                ->map(fn (MonitoredServer $monitored): ServerLight => $board->serverLight($monitored->host)),
        ];
    }
}
