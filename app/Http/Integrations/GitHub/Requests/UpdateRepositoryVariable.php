<?php

namespace App\Http\Integrations\GitHub\Requests;

use App\Http\Integrations\GitHub\Data\Repository;
use Saloon\Contracts\Body\HasBody;
use Saloon\Enums\Method;
use Saloon\Http\Request;
use Saloon\Traits\Body\HasJsonBody;

/**
 * Changes the value of an Actions variable of a repository.
 */
final class UpdateRepositoryVariable extends Request implements HasBody
{
    use HasJsonBody;

    protected Method $method = Method::PATCH;

    public function __construct(
        private readonly Repository $repository,
        private readonly string $name,
        private readonly string $value,
    ) {}

    public function resolveEndpoint(): string
    {
        return "{$this->repository->path()}/actions/variables/{$this->name}";
    }

    /**
     * @return array{name: string, value: string}
     */
    protected function defaultBody(): array
    {
        return ['name' => $this->name, 'value' => $this->value];
    }
}
