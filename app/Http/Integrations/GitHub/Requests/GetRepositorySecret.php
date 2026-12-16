<?php

namespace App\Http\Integrations\GitHub\Requests;

use App\Http\Integrations\GitHub\Data\Repository;
use Carbon\CarbonImmutable;
use Saloon\Enums\Method;
use Saloon\Http\Request;
use Saloon\Http\Response;

/**
 * Reads when an Actions secret of a repository was last written. GitHub never
 * gives a secret's value back; it answers 404 when there is no such secret.
 */
final class GetRepositorySecret extends Request
{
    protected Method $method = Method::GET;

    public function __construct(
        private readonly Repository $repository,
        private readonly string $name,
    ) {}

    public function resolveEndpoint(): string
    {
        return "{$this->repository->path()}/actions/secrets/{$this->name}";
    }

    /**
     * When the secret was last written.
     */
    public function createDtoFromResponse(Response $response): CarbonImmutable
    {
        $updatedAt = $response->json('updated_at');

        return CarbonImmutable::parse(is_string($updatedAt) ? $updatedAt : 'now');
    }
}
