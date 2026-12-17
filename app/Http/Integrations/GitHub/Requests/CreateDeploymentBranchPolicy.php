<?php

namespace App\Http\Integrations\GitHub\Requests;

use App\Http\Integrations\GitHub\Data\Repository;
use Saloon\Contracts\Body\HasBody;
use Saloon\Enums\Method;
use Saloon\Http\Request;
use Saloon\Traits\Body\HasJsonBody;

/**
 * Allows a branch or a tag pattern to use an environment.
 */
final class CreateDeploymentBranchPolicy extends Request implements HasBody
{
    use HasJsonBody;

    protected Method $method = Method::POST;

    /**
     * @param  'branch'|'tag'  $type
     */
    public function __construct(
        private readonly Repository $repository,
        private readonly string $environment,
        private readonly string $type,
        private readonly string $name,
    ) {}

    public function resolveEndpoint(): string
    {
        return "{$this->repository->path()}/environments/{$this->environment}/deployment-branch-policies";
    }

    /**
     * @return array{name: string, type: string}
     */
    protected function defaultBody(): array
    {
        return ['name' => $this->name, 'type' => $this->type];
    }
}
