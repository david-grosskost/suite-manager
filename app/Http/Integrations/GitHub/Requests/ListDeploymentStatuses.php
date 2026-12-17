<?php

namespace App\Http\Integrations\GitHub\Requests;

use App\Http\Integrations\GitHub\Data\DeploymentStatus;
use App\Http\Integrations\GitHub\Data\Repository;
use Carbon\CarbonImmutable;
use Illuminate\Support\Fluent;
use Saloon\Enums\Method;
use Saloon\Http\Request;
use Saloon\Http\Response;

/**
 * The states of one deployment, newest first: the first one is where it stands.
 */
final class ListDeploymentStatuses extends Request
{
    protected Method $method = Method::GET;

    public function __construct(
        private readonly Repository $repository,
        private readonly int $deploymentId,
    ) {}

    public function resolveEndpoint(): string
    {
        return "{$this->repository->path()}/deployments/{$this->deploymentId}/statuses";
    }

    /**
     * @return list<DeploymentStatus>
     */
    public function createDtoFromResponse(Response $response): array
    {
        $items = $response->array();

        return array_values(array_map(
            function (mixed $item): DeploymentStatus {
                $status = new Fluent(is_array($item) ? $item : []);
                $url = $status->string('environment_url')->toString();

                return new DeploymentStatus(
                    state: $status->string('state')->toString(),
                    environmentUrl: $url === '' ? null : $url,
                    createdAt: CarbonImmutable::parse($status->string('created_at', 'now')->toString()),
                );
            },
            $items,
        ));
    }
}
