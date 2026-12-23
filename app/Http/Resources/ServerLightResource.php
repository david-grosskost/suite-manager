<?php

namespace App\Http\Resources;

use App\Support\Monitoring\ServerLight;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @property ServerLight $resource
 */
final class ServerLightResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array{
     *     state: string,
     *     label: string,
     *     name: string,
     *     host: string,
     *     server_id: int|null,
     *     cpu: float|null,
     *     memory: float|null,
     *     disk: float|null,
     * }
     */
    public function toArray(Request $request): array
    {
        return [
            'state' => $this->resource->state->value,
            'label' => $this->resource->state->label(),
            'name' => $this->resource->name,
            'host' => $this->resource->host,
            'server_id' => $this->resource->serverId,
            'cpu' => $this->resource->measures?->cpu,
            'memory' => $this->resource->measures?->memory,
            'disk' => $this->resource->measures?->disk,
        ];
    }
}
