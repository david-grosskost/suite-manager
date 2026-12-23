<?php

namespace App\Http\Resources;

use App\Support\Monitoring\SiteLight;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @property SiteLight $resource
 */
final class SiteLightResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array{
     *     state: string,
     *     label: string,
     *     name: string,
     *     client_slug: string|null,
     *     address: string|null,
     *     server: string|null,
     *     duration_ms: int|null,
     *     certificate_days: int|null,
     *     backup: array{state: string, label: string}|null,
     * }
     */
    public function toArray(Request $request): array
    {
        return [
            'state' => $this->resource->state->value,
            'label' => $this->resource->state->label(),
            'name' => $this->resource->name,
            'client_slug' => $this->resource->clientSlug,
            'address' => $this->resource->measures?->address,
            'server' => $this->resource->measures?->server,
            'duration_ms' => $this->resource->measures?->duration_ms,
            'certificate_days' => $this->resource->measures?->certificate_days,
            'backup' => $this->resource->backup === null ? null : [
                'state' => $this->resource->backup->value,
                'label' => $this->resource->backup->label(),
            ],
        ];
    }
}
