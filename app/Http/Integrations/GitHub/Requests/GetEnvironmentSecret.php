<?php

namespace App\Http\Integrations\GitHub\Requests;

use App\Http\Integrations\GitHub\Data\Repository;
use Carbon\CarbonImmutable;
use Saloon\Enums\Method;
use Saloon\Http\Request;
use Saloon\Http\Response;

/**
 * When a secret of one environment was last written (GitHub never gives its
 * value back); 404 when it does not exist.
 */
final class GetEnvironmentSecret extends Request
{
    protected Method $method = Method::GET;

    public function __construct(
        private readonly Repository $repository,
        private readonly string $environment,
        private readonly string $name,
    ) {}

    public function resolveEndpoint(): string
    {
        return "{$this->repository->path()}/environments/{$this->environment}/secrets/{$this->name}";
    }

    public function createDtoFromResponse(Response $response): CarbonImmutable
    {
        $updatedAt = $response->json('updated_at');

        return CarbonImmutable::parse(is_string($updatedAt) ? $updatedAt : 'now');
    }
}
