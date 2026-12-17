<?php

namespace App\Http\Integrations\GitHub\Requests;

use App\Http\Integrations\GitHub\Data\Repository;
use Saloon\Enums\Method;
use Saloon\Http\Request;

/**
 * The release of a tag; GitHub answers 404 while it does not exist.
 */
final class GetReleaseByTag extends Request
{
    protected Method $method = Method::GET;

    public function __construct(
        private readonly Repository $repository,
        private readonly string $tag,
    ) {}

    public function resolveEndpoint(): string
    {
        return "{$this->repository->path()}/releases/tags/{$this->tag}";
    }
}
