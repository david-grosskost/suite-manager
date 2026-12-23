<?php

namespace App\Actions\Monitoring;

use App\Actions\Clients\ReadClients;
use App\Enums\BackupKind;
use App\Models\BackupAttempt;
use App\Models\BackupRepository;
use App\Models\BackupSnapshot;
use App\Models\Server;
use App\Models\StandbyPlan;
use App\Support\Clients\ClientRow;
use App\Support\Clients\ClientServers;
use App\Support\Monitoring\BackupBoard;
use App\Support\Monitoring\ServerBackups;

/**
 * The « Sauvegardes » tab of a server: its latest run, its repository, and its
 * productions: those that are there, and those its latest nightly backup holds.
 */
final class ReadServerBackups
{
    public function __construct(
        private readonly ReadBackups $readBackups,
        private readonly ReadClients $readClients,
        private readonly ClientServers $servers,
    ) {}

    public function handle(Server $server): ServerBackups
    {
        $board = $this->readBackups->handle();
        $host = $server->host;
        $mine = fn (BackupSnapshot|BackupAttempt|BackupRepository|StandbyPlan $line): bool => BackupBoard::same($line->server, $host);

        $nights = $board->snapshots->filter(fn (BackupSnapshot $snapshot): bool => $snapshot->kind === BackupKind::Backup && $snapshot->type === BackupBoard::NIGHTLY && $mine($snapshot));
        $rows = $this->servers->rows($this->readClients->handle())->keyBy(fn (ClientRow $row): string => $row->client->slug());

        $productions = $nights->where('snapshot', $nights->first()?->snapshot)->toBase()->map(fn (BackupSnapshot $snapshot): ?string => $snapshot->client)
            ->merge($board->plans->filter($mine)->toBase()->map(fn (StandbyPlan $plan): string => $plan->client))
            ->filter()->unique()->sort()->values()
            ->map(fn (string $slug): array => ['name' => $rows->get($slug)?->name(), 'backups' => $board->production($slug, $host, $rows->get($slug))]);

        return new ServerBackups(
            board: $board,
            repository: $board->repository(BackupKind::Backup, $host),
            lastRun: $board->attempts->first(fn (BackupAttempt $attempt): bool => $attempt->kind === BackupKind::Backup && $mine($attempt)),
            standbyRepositories: $board->repositories->filter(fn (BackupRepository $repository): bool => $repository->kind === BackupKind::Standby && $mine($repository))->values(),
            productions: array_values($productions->all()),
        );
    }
}
