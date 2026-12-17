<?php

namespace App\Http\Integrations\GitHub\Requests;

use App\Http\Integrations\GitHub\Data\Repository;
use Saloon\Enums\Method;
use Saloon\Http\Request;

/**
 * Removes a variable of one environment; 404 when there is none.
 */
final class DeleteEnvironmentVariable extends Request
{
    protected Method $method = Method::DELETE;

    public function __construct(
        private readonly Repository $repository,
        private readonly string $environment,
        private readonly string $name,
    ) {}

    public function resolveEndpoint(): string
    {
        return "{$this->repository->path()}/environments/{$this->environment}/variables/{$this->name}";
    }
}
