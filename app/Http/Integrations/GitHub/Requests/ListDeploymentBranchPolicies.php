<?php

namespace App\Http\Integrations\GitHub\Requests;

use App\Http\Integrations\GitHub\Data\Repository;
use Saloon\Enums\Method;
use Saloon\Http\Request;
use Saloon\Http\Response;

/**
 * The branches and tags allowed to use an environment (custom policies).
 */
final class ListDeploymentBranchPolicies extends Request
{
    protected Method $method = Method::GET;

    public function __construct(
        private readonly Repository $repository,
        private readonly string $environment,
    ) {}

    public function resolveEndpoint(): string
    {
        return "{$this->repository->path()}/environments/{$this->environment}/deployment-branch-policies";
    }

    /**
     * @return array<string, mixed>
     */
    protected function defaultQuery(): array
    {
        return ['per_page' => 100];
    }

    /**
     * Their ids by "type:name", such as tag:v*.
     *
     * @return array<string, int>
     */
    public function createDtoFromResponse(Response $response): array
    {
        $policies = $response->json('branch_policies');
        $ids = [];

        foreach (is_array($policies) ? $policies : [] as $policy) {
            if (is_array($policy) && is_string($policy['name'] ?? null) && is_int($policy['id'] ?? null)) {
                $type = is_string($policy['type'] ?? null) ? $policy['type'] : 'branch';
                $ids["{$type}:{$policy['name']}"] = $policy['id'];
            }
        }

        return $ids;
    }
}
