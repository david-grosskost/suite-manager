<?php

namespace App\Http\Integrations\GitHub\Requests;

use App\Http\Integrations\GitHub\Data\Repository;
use Saloon\Contracts\Body\HasBody;
use Saloon\Enums\Method;
use Saloon\Http\Request;
use Saloon\Traits\Body\HasJsonBody;

/**
 * Creates an Actions variable in a repository. Variables are readable by
 * anyone with access to the repository: never a secret.
 */
final class CreateRepositoryVariable extends Request implements HasBody
{
    use HasJsonBody;

    protected Method $method = Method::POST;

    public function __construct(
        private readonly Repository $repository,
        private readonly string $name,
        private readonly string $value,
    ) {}

    public function resolveEndpoint(): string
    {
        return "{$this->repository->path()}/actions/variables";
    }

    /**
     * @return array{name: string, value: string}
     */
    protected function defaultBody(): array
    {
        return ['name' => $this->name, 'value' => $this->value];
    }
}
