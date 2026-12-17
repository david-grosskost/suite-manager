<?php

namespace App\Http\Integrations\GitHub\Requests;

use App\Http\Integrations\GitHub\Data\Repository;
use Saloon\Contracts\Body\HasBody;
use Saloon\Enums\Method;
use Saloon\Http\Request;
use Saloon\Traits\Body\HasJsonBody;

/**
 * Creates a ruleset of a repository, or replaces it whole when its id is
 * given.
 */
final class SaveRuleset extends Request implements HasBody
{
    use HasJsonBody;

    /**
     * @param  array<string, mixed>  $ruleset  name, target, enforcement, conditions, rules
     */
    public function __construct(
        private readonly Repository $repository,
        private readonly array $ruleset,
        private readonly ?int $id = null,
    ) {
        $this->method = $id === null ? Method::POST : Method::PUT;
    }

    public function resolveEndpoint(): string
    {
        return "{$this->repository->path()}/rulesets".($this->id === null ? '' : "/{$this->id}");
    }

    /**
     * @return array<string, mixed>
     */
    protected function defaultBody(): array
    {
        return $this->ruleset;
    }
}
