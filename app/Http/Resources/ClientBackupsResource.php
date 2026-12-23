<?php

namespace App\Http\Resources;

use App\Enums\BackupKind;
use App\Enums\StandbySetting;
use App\Models\BackupSnapshot;
use App\Models\StandbyPlan;
use App\Support\Monitoring\BackupBoard;
use App\Support\Monitoring\ClientBackupsPage;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Collection;

/**
 * @property ClientBackupsPage $resource
 */
final class ClientBackupsResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array{
     *     in_production: bool,
     *     read_at: string|null,
     *     nightly: BackupLightResource,
     *     standby: BackupLightResource,
     *     standby_applied: array{label: string, reason: string|null},
     *     backups: list<array{id: int, taken_at: string, type_label: string|null, snapshot: string, server: string, kept_on: string|null}>,
     *     copies: list<array{id: int, taken_at: string, type_label: string|null, snapshot: string, server: string, kept_on: string|null}>,
     * }
     */
    public function toArray(Request $request): array
    {
        return [
            'in_production' => $this->resource->inProduction,
            'read_at' => $this->resource->board->readAt?->toIso8601String(),
            'nightly' => new BackupLightResource($this->resource->lights->nightly),
            'standby' => new BackupLightResource($this->resource->lights->standby),
            'standby_applied' => $this->applied($this->resource->plan),
            'backups' => $this->dates($this->resource->backups),
            'copies' => $this->dates($this->resource->copies),
        ];
    }

    /**
     * What the server does, in the words of the setting.
     *
     * @return array{label: string, reason: string|null}
     */
    private function applied(?StandbyPlan $plan): array
    {
        return match (true) {
            $plan === null => ['label' => __('clients.standby.applied_unknown'), 'reason' => null],
            $plan->interval_seconds !== null => ['label' => StandbySetting::intervalLabel($plan->interval_seconds), 'reason' => null],
            default => [
                'label' => StandbySetting::Off->label(),
                'reason' => $plan->disabled_reason === 'off' ? null : BackupBoard::reason($plan->disabled_reason),
            ],
        };
    }

    /**
     * @param  Collection<int, BackupSnapshot>  $snapshots
     * @return list<array{id: int, taken_at: string, type_label: string|null, snapshot: string, server: string, kept_on: string|null}>
     */
    private function dates(Collection $snapshots): array
    {
        return array_values($snapshots->toBase()->map(fn (BackupSnapshot $snapshot): array => [
            'id' => $snapshot->id,
            'taken_at' => $snapshot->taken_at->toIso8601String(),
            'type_label' => $snapshot->kind === BackupKind::Backup ? BackupLightResource::typeLabel($snapshot->type) : null,
            'snapshot' => $snapshot->snapshot,
            'server' => $this->resource->board->serverName($snapshot->server),
            'kept_on' => $snapshot->kept_on === null ? null : $this->resource->board->serverName($snapshot->kept_on),
        ])->all());
    }
}
