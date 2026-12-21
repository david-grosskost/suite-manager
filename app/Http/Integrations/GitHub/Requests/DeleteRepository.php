<?php

namespace App\Http\Integrations\GitHub\Requests;

use App\Http\Integrations\GitHub\Data\Repository;
use Saloon\Enums\Method;
use Saloon\Http\Request;

/**
 * Deletes a repository for good (the App needs Administration in write).
 * GitHub answers 404 when it is already gone.
 */
final class DeleteRepository extends Request
{
    protected Method $method = Method::DELETE;

    public function __construct(private readonly Repository $repository) {}

    public function resolveEndpoint(): string
    {
        return $this->repository->path();
    }
}
