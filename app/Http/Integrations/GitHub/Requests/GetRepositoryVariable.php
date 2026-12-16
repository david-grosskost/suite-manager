<?php

namespace App\Http\Integrations\GitHub\Requests;

use App\Http\Integrations\GitHub\Data\Repository;
use Saloon\Enums\Method;
use Saloon\Http\Request;
use Saloon\Http\Response;

/**
 * Reads an Actions variable of a repository. GitHub answers 404 when the
 * repository has no such variable.
 */
final class GetRepositoryVariable extends Request
{
    protected Method $method = Method::GET;

    public function __construct(
        private readonly Repository $repository,
        private readonly string $name,
    ) {}

    public function resolveEndpoint(): string
    {
        return "{$this->repository->path()}/actions/variables/{$this->name}";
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
