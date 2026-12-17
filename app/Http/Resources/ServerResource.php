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
     *     hosting_provider: array{id: int, name: string},
     *     ssh_host_key: string,
     *     hosts_demos: bool,
     *     hosts_staging: bool,
     *     hosts_production: bool,
     *     comment: string|null,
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
            'hosting_provider' => ['id' => $this->hostingProvider->id, 'name' => $this->hostingProvider->name],
            'ssh_host_key' => $this->ssh_host_key,
            'hosts_demos' => $this->hosts_demos,
            'hosts_staging' => $this->hosts_staging,
            'hosts_production' => $this->hosts_production,
            'comment' => $this->comment,
            'is_active' => $this->isActive(),
            'reachability' => [
                'reachable' => $this->reachable,
                'checked_at' => $this->reachability_checked_at?->toIso8601String(),
                'changed_at' => $this->reachability_changed_at?->toIso8601String(),
            ],
            'can' => [
                'update' => $actor?->can('update', $this->resource) ?? false,
                'retire' => $actor?->can('retire', $this->resource) ?? false,
                'reactivate' => $actor?->can('reactivate', $this->resource) ?? false,
                'check_reachability' => $actor?->can('checkReachability', $this->resource) ?? false,
            ],
        ];
    }
}
