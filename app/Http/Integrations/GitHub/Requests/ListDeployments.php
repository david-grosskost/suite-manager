<?php

namespace App\Http\Integrations\GitHub\Requests;

use App\Http\Integrations\GitHub\Data\Deployment;
use App\Http\Integrations\GitHub\Data\Repository;
use Carbon\CarbonImmutable;
use Illuminate\Support\Fluent;
use Saloon\Enums\Method;
use Saloon\Http\Request;
use Saloon\Http\Response;

/**
 * The latest deployments of one environment of a repository, newest first.
 */
final class ListDeployments extends Request
{
    protected Method $method = Method::GET;

    public function __construct(
        private readonly Repository $repository,
        private readonly string $environment,
        private readonly int $perPage = 10,
    ) {}

    public function resolveEndpoint(): string
    {
        return "{$this->repository->path()}/deployments";
    }

    /**
     * @return array{environment: string, per_page: int}
     */
    protected function defaultQuery(): array
    {
        return ['environment' => $this->environment, 'per_page' => $this->perPage];
    }

    /**
     * @return list<Deployment>
     */
    public function createDtoFromResponse(Response $response): array
    {
        $items = $response->array();

        return array_values(array_map(
            function (mixed $item): Deployment {
                $deployment = new Fluent(is_array($item) ? $item : []);

                return new Deployment(
                    id: $deployment->integer('id'),
                    ref: $deployment->string('ref')->toString(),
                    createdAt: CarbonImmutable::parse($deployment->string('created_at', 'now')->toString()),
                );
            },
            $items,
        ));
    }
}
