<?php

namespace App\Http\Resources;

use App\Support\Monitoring\BackupLight;
use Carbon\CarbonInterface;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @property BackupLight $resource
 */
final class BackupLightResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array{state: string, label: string, taken_at: string|null, age: string|null, server: string|null, detail: string|null}
     */
    public function toArray(Request $request): array
    {
        return [
            'state' => $this->resource->state->value,
            'label' => $this->resource->state->label(),
            'taken_at' => $this->resource->takenAt?->toIso8601String(),
            'age' => $this->resource->takenAt === null ? null : self::age($this->resource->takenAt),
            'server' => $this->resource->server,
            'detail' => $this->resource->detail,
        ];
    }

    /**
     * How long ago, in French.
     */
    public static function age(CarbonInterface $date): string
    {
        return $date->locale('fr')->diffForHumans();
    }

    /**
     * The tag of a backup, in French; one we do not know, as it is.
     */
    public static function typeLabel(?string $type): string
    {
        $key = 'monitoring.backups.types.'.($type ?? 'other');

        return trans()->has($key) ? __($key) : (string) $type;
    }
}
