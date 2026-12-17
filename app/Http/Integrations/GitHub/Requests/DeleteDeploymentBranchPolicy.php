<?php

namespace App\Http\Integrations\GitHub\Requests;

use App\Http\Integrations\GitHub\Data\Repository;
use Saloon\Enums\Method;
use Saloon\Http\Request;

/**
 * Removes a branch or tag pattern from those allowed to use an environment.
 */
final class DeleteDeploymentBranchPolicy extends Request
{
    protected Method $method = Method::DELETE;

    public function __construct(
        private readonly Repository $repository,
        private readonly string $environment,
        private readonly int $id,
    ) {}

    public function resolveEndpoint(): string
    {
        return "{$this->repository->path()}/environments/{$this->environment}/deployment-branch-policies/{$this->id}";
    }
}
