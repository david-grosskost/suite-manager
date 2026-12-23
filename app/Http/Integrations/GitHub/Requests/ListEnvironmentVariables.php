<?php

namespace App\Http\Integrations\GitHub\Requests;

use App\Http\Integrations\GitHub\Data\Repository;
use Carbon\CarbonImmutable;
use Saloon\Enums\Method;
use Saloon\Http\Request;
use Saloon\Http\Response;

/**
 * The variables of one environment of a repository, by name, with when each
 * was last changed. GitHub answers 404 when the environment does not exist.
 */
final class ListEnvironmentVariables extends Request
{
    protected Method $method = Method::GET;

    public function __construct(
        private readonly Repository $repository,
        private readonly string $environment,
    ) {}

    public function resolveEndpoint(): string
    {
        return "{$this->repository->path()}/environments/{$this->environment}/variables";
    }

    /**
     * @return array<string, array{value: string, updated_at: CarbonImmutable|null}>
     */
    public function createDtoFromResponse(Response $response): array
    {
        $variables = [];

        foreach ((array) $response->json('variables') as $variable) {
            if (is_array($variable) && is_string($variable['name'] ?? null) && is_string($variable['value'] ?? null)) {
                $updatedAt = $variable['updated_at'] ?? null;
                $variables[$variable['name']] = [
                    'value' => $variable['value'],
                    'updated_at' => is_string($updatedAt) ? CarbonImmutable::parse($updatedAt) : null,
                ];
            }
        }

        return $variables;
    }

    /**
     * GitHub's most per page: an environment holds about ten.
     *
     * @return array<string, int>
     */
    protected function defaultQuery(): array
    {
        return ['per_page' => 30];
    }
}
