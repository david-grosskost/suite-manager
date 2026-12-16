<?php

namespace App\Http\Integrations\GitHub\Requests;

use App\Http\Integrations\GitHub\Data\PullRequest;
use App\Http\Integrations\GitHub\Data\Repository;
use Saloon\Enums\Method;
use Saloon\Http\Request;
use Saloon\Http\Response;

/**
 * One pull request, with its mergeable_state (clean: mergeable, every
 * required check passed, nothing blocks it).
 */
final class GetPullRequest extends Request
{
    protected Method $method = Method::GET;

    public function __construct(
        private readonly Repository $repository,
        private readonly int $number,
    ) {}

    public function resolveEndpoint(): string
    {
        return "{$this->repository->path()}/pulls/{$this->number}";
    }

    public function createDtoFromResponse(Response $response): PullRequest
    {
        return PullRequest::fromGitHub($response->array());
    }
}
