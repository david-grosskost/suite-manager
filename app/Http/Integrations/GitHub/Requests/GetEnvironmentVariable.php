<?php

namespace App\Http\Integrations\GitHub\Requests;

use App\Http\Integrations\GitHub\Data\Repository;
use Saloon\Enums\Method;
use Saloon\Http\Request;
use Saloon\Http\Response;

/**
 * Reads a variable of one environment of a repository (production…). GitHub
 * answers 404 when the environment or the variable does not exist.
 */
final class GetEnvironmentVariable extends Request
{
    protected Method $method = Method::GET;

    public function __construct(
        private readonly Repository $repository,
        private readonly string $environment,
        private readonly string $name,
    ) {}

    public function resolveEndpoint(): string
    {
        return "{$this->repository->path()}/environments/{$this->environment}/variables/{$this->name}";
    }

    /**
     * The variable's value.
     */
    public function createDtoFromResponse(Response $response): string
    {
        $value = $response->json('value');

        return is_string($value) ? $value : '';
    }
}
