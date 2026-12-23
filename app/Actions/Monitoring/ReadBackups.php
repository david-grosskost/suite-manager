<?php

namespace App\Actions\Monitoring;

use App\Models\BackupAttempt;
use App\Models\BackupRepository;
use App\Models\BackupSnapshot;
use App\Models\Client;
use App\Models\ClientMove;
use App\Models\Server;
use App\Models\StandbyPlan;
use App\Support\Monitoring\BackupBoard;
use App\Support\Monitoring\BackupReading;
use App\Support\Monitoring\MonitoringSettings;

/**
 * What the servers last said of their backups, for the pages: the database
 * only, never a request to Grafana.
 */
final class ReadBackups
{
    public function __construct(
        private readonly MonitoringSettings $settings,
        private readonly BackupReading $reading,
    ) {}

    public function handle(): BackupBoard
    {
        return new BackupBoard(
            configured: $this->settings->isConfigured(),
            current: $this->reading->isCurrent(),
            readAt: $this->reading->readAt(),
            repositories: BackupRepository::query()->orderBy('server')->orderBy('kept_on')->get(),
            snapshots: BackupSnapshot::query()->orderByDesc('taken_at')->orderByDesc('id')->get(),
            attempts: BackupAttempt::query()->orderByDesc('attempted_at')->get(),
            plans: StandbyPlan::query()->orderBy('client')->get(),
            serverNames: Server::query()->get(['host', 'name'])->toBase()
                ->mapWithKeys(fn (Server $server): array => [mb_strtolower($server->host) => $server->name]),
            promotions: Client::query()->whereNotNull('promoted_at')->get(['repository', 'promoted_at'])->toBase()
                ->mapWithKeys(fn (Client $client): array => $client->promoted_at === null ? [] : [$client->repository => $client->promoted_at]),
            moves: ClientMove::query()->whereNotNull('production_moved_at')->whereNotNull('production_server_id')
                ->with('productionServer')->latest('production_moved_at')->get(),
        );
    }
}
