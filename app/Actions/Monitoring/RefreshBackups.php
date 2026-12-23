<?php

namespace App\Actions\Monitoring;

use App\Enums\ClientRetirementState;
use App\Http\Integrations\Grafana\GrafanaConnector;
use App\Http\Integrations\Grafana\Requests\QueryBackups;
use App\Models\BackupAttempt;
use App\Models\BackupRepository;
use App\Models\BackupSnapshot;
use App\Models\Client;
use App\Models\ClientRetirement;
use App\Models\ClientSnapshot;
use App\Models\StandbyPlan;
use App\Support\Monitoring\BackupMeasures;
use App\Support\Monitoring\BackupReading;
use App\Support\Monitoring\GrafanaFailure;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Reads in Grafana the backups and the standby copies the servers publish, and
 * records them for the pages, which never read Grafana. All or nothing: a
 * failed reading leaves what was recorded, and says so.
 */
final class RefreshBackups
{
    /** What a server said before it went silent is kept this long. */
    public const int KEPT_DAYS = 30;

    public function __construct(
        private readonly GrafanaConnector $grafana,
        private readonly BackupReading $reading,
    ) {}

    /**
     * Null when everything was read, else why it could not be.
     */
    public function handle(): ?string
    {
        try {
            $measures = BackupMeasures::fromPrometheus($this->grafana->send(new QueryBackups)->json());

            // The scheduler and « Actualiser » may come at the same second.
            Cache::lock('monitoring.backups', 30)->block(10, fn () => DB::transaction(fn () => $this->record($measures)));
        } catch (Throwable $exception) {
            $reason = GrafanaFailure::reason($exception);
            $this->reading->failed($reason);

            return $reason;
        }

        $this->reading->succeeded();

        return null;
    }

    private function record(BackupMeasures $measures): void
    {
        // A server that went silent keeps its lines, no longer current: its
        // copies, kept elsewhere, matter most when it is down.
        // Through the base query: updated_at stays the last time it was seen.
        BackupRepository::query()->toBase()->update(['current' => false]);
        $gone = BackupRepository::query()->where('updated_at', '<', now()->subDays(self::KEPT_DAYS))->toBase()->distinct()->pluck('server')->all();

        foreach ([BackupRepository::class, BackupSnapshot::class, BackupAttempt::class, StandbyPlan::class] as $model) {
            $model::query()->whereIn('server', [...$measures->servers, ...$gone])->delete();
        }

        $retired = $this->retiredClients();
        $kept = fn (array $row): bool => ! in_array($row['client'] ?? null, $retired, true);

        foreach ($measures->repositories as $row) {
            BackupRepository::query()->create([...$row, 'current' => true]);
        }

        foreach (array_filter($measures->attempts, $kept) as $row) {
            BackupAttempt::query()->create($row);
        }

        foreach (array_filter($measures->plans, $kept) as $row) {
            StandbyPlan::query()->create($row);
        }

        // Hundreds of lines: inserted together.
        $now = now();
        foreach (array_chunk(array_filter($measures->snapshots, $kept), 500) as $rows) {
            BackupSnapshot::query()->insert(array_map(
                fn (array $row): array => [...$row, 'kind' => $row['kind']->value, 'created_at' => $now, 'updated_at' => $now],
                $rows,
            ));
        }
    }

    /**
     * The clients retired, whose lines were erased with their other traces
     * (EraseClientTraces): not recorded again while a server still has them.
     * One created again under the same slug is.
     *
     * @return list<string>
     */
    private function retiredClients(): array
    {
        return array_values(ClientRetirement::query()
            ->where('state', ClientRetirementState::Done)
            ->whereNotIn('repository', ClientSnapshot::query()->select('repository'))
            ->whereNotIn('repository', Client::query()->select('repository'))
            ->get(['slug'])
            ->map(fn (ClientRetirement $retirement): string => $retirement->slug)
            ->all());
    }
}
