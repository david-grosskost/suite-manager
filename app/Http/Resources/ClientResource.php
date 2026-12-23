<?php

namespace App\Http\Resources;

use App\Support\Clients\ClientRow;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @property ClientRow $resource
 */
final class ClientResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array{
     *     slug: string,
     *     name: string,
     *     repository: string,
     *     html_url: string,
     *     production_url: string|null,
     *     deploy_host: string|null,
     *     server: array{id: int, name: string}|null,
     *     standby_server: array{id: int, name: string}|null,
     *     staging: array{host: string, server: array{id: int, name: string}|null}|null,
     *     deployed: array{version: string, at: string|null}|null,
     *     release: array{tag: string, at: string|null, newer: bool}|null,
     *     error: string|null,
     *     creation: array{step: string, label: string, failed: bool}|null,
     *     security: array{state: string, label: string, former: string|null}|null,
     * }
     */
    public function toArray(Request $request): array
    {
        $client = $this->resource->client;
        $server = $this->resource->server;
        $staging = $this->resource->stagingServer;

        return [
            'slug' => $client->slug(),
            'name' => $this->resource->name(),
            'repository' => $client->repository,
            'html_url' => $client->htmlUrl,
            'production_url' => $client->productionUrl(),
            'deploy_host' => $client->deployHost,
            'server' => $server !== null ? ['id' => $server->id, 'name' => $server->name] : null,
            // The server that takes the production over (set on the production's server).
            'standby_server' => $server?->standbyServer !== null ? ['id' => $server->standbyServer->id, 'name' => $server->standbyServer->name] : null,
            'staging' => $client->stagingDeployHost === null ? null : [
                'host' => $client->stagingDeployHost,
                'server' => $staging !== null ? ['id' => $staging->id, 'name' => $staging->name] : null,
            ],
            'deployed' => $client->deployedVersion !== null
                ? ['version' => $client->deployedVersion, 'at' => $client->deployedAt?->toIso8601String()]
                : null,
            'release' => $client->latestRelease !== null
                ? ['tag' => $client->latestRelease, 'at' => $client->releasedAt?->toIso8601String(), 'newer' => $client->releaseIsNewer()]
                : null,
            'error' => $client->error,
            'creation' => $this->resource->creation === null ? null : [
                'step' => $this->resource->creation->step->value,
                'label' => $this->resource->creation->step->label(),
                'failed' => $this->resource->creation->hasFailed(),
            ],
            // In the list only: a client's page has its own tab.
            'security' => $this->resource->security === null ? null : [
                'state' => $this->resource->security->state(),
                'label' => $this->resource->security->label(),
                'former' => $this->resource->security->formerResult(),
            ],
        ];
    }
}
