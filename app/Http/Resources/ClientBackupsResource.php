<?php

namespace App\Http\Resources;

use App\Enums\BackupKind;
use App\Models\BackupSnapshot;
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
            'backups' => $this->dates($this->resource->backups),
            'copies' => $this->dates($this->resource->copies),
        ];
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
