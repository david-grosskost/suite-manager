<?php

namespace App\Http\Integrations\GitHub\Requests;

use App\Http\Integrations\GitHub\Data\Repository;
use Saloon\Enums\Method;
use Saloon\Http\Request;
use Saloon\Http\Response;

/**
 * The rulesets of a repository itself (not those of an organization).
 */
final class ListRulesets extends Request
{
    protected Method $method = Method::GET;

    public function __construct(private readonly Repository $repository) {}

    public function resolveEndpoint(): string
    {
        return "{$this->repository->path()}/rulesets";
    }

    /**
     * @return array<string, mixed>
     */
    protected function defaultQuery(): array
    {
        return ['includes_parents' => 'false', 'per_page' => 100];
    }

    /**
     * Their ids by name.
     *
     * @return array<string, int>
     */
    public function createDtoFromResponse(Response $response): array
    {
        $ids = [];

        foreach ($response->array() as $ruleset) {
            if (is_array($ruleset) && is_string($ruleset['name'] ?? null) && is_int($ruleset['id'] ?? null)) {
                $ids[$ruleset['name']] = $ruleset['id'];
            }
        }

        return $ids;
    }
}
