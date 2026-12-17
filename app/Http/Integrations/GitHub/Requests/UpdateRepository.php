<?php

namespace App\Http\Integrations\GitHub\Requests;

use App\Http\Integrations\GitHub\Data\Repository;
use Saloon\Contracts\Body\HasBody;
use Saloon\Enums\Method;
use Saloon\Http\Request;
use Saloon\Traits\Body\HasJsonBody;

/**
 * Changes the options of a repository (merge methods, security…): only the
 * options given.
 */
final class UpdateRepository extends Request implements HasBody
{
    use HasJsonBody;

    protected Method $method = Method::PATCH;

    /**
     * @param  array<string, mixed>  $options
     */
    public function __construct(
        private readonly Repository $repository,
        private readonly array $options,
    ) {}

    public function resolveEndpoint(): string
    {
        return $this->repository->path();
    }

    /**
     * @return array<string, mixed>
     */
    protected function defaultBody(): array
    {
        return $this->options;
    }
}
