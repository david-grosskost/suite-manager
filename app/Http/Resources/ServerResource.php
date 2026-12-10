<?php

namespace App\Http\Resources;

use App\Models\Server;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Server
 */
final class ServerResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array{
     *     id: int,
     *     name: string,
     *     host: string,
     *     provider: array{value: string, label: string},
     *     ssh_host_key: string,
     *     hosts_demos: bool,
     *     hosts_staging: bool,
     *     hosts_production: bool,
     *     is_active: bool,
     *     can: array{update: bool, retire: bool, reactivate: bool},
     * }
     */
    public function toArray(Request $request): array
    {
        $actor = $request->user();

        return [
            'id' => $this->id,
            'name' => $this->name,
            'host' => $this->host,
            'provider' => ['value' => $this->provider->value, 'label' => $this->provider->label()],
            'ssh_host_key' => $this->ssh_host_key,
            'hosts_demos' => $this->hosts_demos,
            'hosts_staging' => $this->hosts_staging,
            'hosts_production' => $this->hosts_production,
            'is_active' => $this->isActive(),
            'can' => [
                'update' => $actor?->can('update', $this->resource) ?? false,
                'retire' => $actor?->can('retire', $this->resource) ?? false,
                'reactivate' => $actor?->can('reactivate', $this->resource) ?? false,
            ],
        ];
    }
}
