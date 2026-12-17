<?php

namespace App\Http\Integrations\GitHub\Requests;

use App\Http\Integrations\GitHub\Data\Release;
use App\Http\Integrations\GitHub\Data\Repository;
use Saloon\Enums\Method;
use Saloon\Http\Request;
use Saloon\Http\Response;

/**
 * The latest published release of a repository. GitHub answers 404 when
 * there is none yet.
 */
final class GetLatestRelease extends Request
{
    protected Method $method = Method::GET;

    public function __construct(private readonly Repository $repository) {}

    public function resolveEndpoint(): string
    {
        return "{$this->repository->path()}/releases/latest";
    }

    public function createDtoFromResponse(Response $response): Release
    {
        return ListReleases::release($response->array());
    }
}
