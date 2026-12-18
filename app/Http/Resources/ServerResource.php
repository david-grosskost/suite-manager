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
     *     reachability: array{reachable: bool|null, checked_at: string|null, changed_at: string|null},
     *     delete_blocked_by: string|null,
     *     can: array{update: bool, delete: bool, check_reachability: bool},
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
            'reachability' => [
                'reachable' => $this->reachable,
                'checked_at' => $this->reachability_checked_at?->toIso8601String(),
                'changed_at' => $this->reachability_changed_at?->toIso8601String(),
            ],
            // Why it cannot be deleted (something installed on it): set by the
            // servers list (ServerController::data), null elsewhere.
            'delete_blocked_by' => $this->deleteBlockedBy(),
            'can' => [
                'update' => $actor?->can('update', $this->resource) ?? false,
                'delete' => $actor?->can('delete', $this->resource) ?? false,
                'check_reachability' => $actor?->can('checkReachability', $this->resource) ?? false,
            ],
        ];
    }

    private function deleteBlockedBy(): ?string
    {
        /** @var Server $server */
        $server = $this->resource;
        $reason = $server->getAttribute('delete_blocked_by');

        return is_string($reason) ? $reason : null;
    }
}
