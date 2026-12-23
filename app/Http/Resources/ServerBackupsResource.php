<?php

namespace App\Http\Resources;

use App\Models\BackupRepository;
use App\Support\Monitoring\ServerBackups;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @property ServerBackups $resource
 */
final class ServerBackupsResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array{
     *     known: bool,
     *     read_at: string|null,
     *     last_run: array{at: string, age: string, type_label: string, succeeded: bool}|null,
     *     size_bytes: int|null,
     *     standby_sizes: list<array{server: string, size_bytes: int|null}>,
     *     productions: list<array{slug: string, name: string, known: bool, nightly: BackupLightResource, standby: BackupLightResource}>,
     * }
     */
    public function toArray(Request $request): array
    {
        $run = $this->resource->lastRun;

        return [
            'known' => $this->resource->board->isKnown($this->resource->repository),
            'read_at' => $this->resource->repository?->read_at?->toIso8601String(),
            'last_run' => $run === null ? null : [
                'at' => $run->attempted_at->toIso8601String(),
                'age' => BackupLightResource::age($run->attempted_at),
                'type_label' => BackupLightResource::typeLabel($run->type),
                'succeeded' => $run->succeeded,
            ],
            'size_bytes' => $this->resource->repository?->size_bytes,
            'standby_sizes' => array_values($this->resource->standbyRepositories->toBase()->map(fn (BackupRepository $repository): array => [
                'server' => $this->resource->board->serverName((string) $repository->kept_on),
                'size_bytes' => $repository->size_bytes,
            ])->all()),
            'productions' => array_map(fn (array $production): array => [
                'slug' => $production['backups']->slug,
                'name' => $production['name'] ?? $production['backups']->slug,
                'known' => $production['name'] !== null,
                'nightly' => new BackupLightResource($production['backups']->nightly),
                'standby' => new BackupLightResource($production['backups']->standby),
            ], $this->resource->productions),
        ];
    }
}
