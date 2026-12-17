<?php

namespace App\Http\Integrations\GitHub\Requests;

use App\Http\Integrations\GitHub\Data\Repository;
use Saloon\Enums\Method;
use Saloon\Http\Request;

/**
 * Reads a repository; GitHub answers 404 when it does not exist (or the App
 * cannot see it).
 */
final class GetRepository extends Request
{
    protected Method $method = Method::GET;

    public function __construct(private readonly Repository $repository) {}

    public function resolveEndpoint(): string
    {
        return $this->repository->path();
    }
}
