<?php

namespace App\Http\Integrations\GitHub\Requests;

use App\Http\Integrations\GitHub\Data\Repository;
use Saloon\Contracts\Body\HasBody;
use Saloon\Enums\Method;
use Saloon\Http\Request;
use Saloon\Traits\Body\HasJsonBody;

/**
 * Creates a variable of an environment, or changes its value when it exists.
 * Variables are readable by anyone with access to the repository: never a
 * secret.
 */
final class SaveEnvironmentVariable extends Request implements HasBody
{
    use HasJsonBody;

    public function __construct(
        private readonly Repository $repository,
        private readonly string $environment,
        private readonly string $name,
        private readonly string $value,
        private readonly bool $exists,
    ) {
        $this->method = $exists ? Method::PATCH : Method::POST;
    }

    public function resolveEndpoint(): string
    {
        $variables = "{$this->repository->path()}/environments/{$this->environment}/variables";

        return $this->exists ? "{$variables}/{$this->name}" : $variables;
    }

    /**
     * @return array{name: string, value: string}
     */
    protected function defaultBody(): array
    {
        return ['name' => $this->name, 'value' => $this->value];
    }
}
