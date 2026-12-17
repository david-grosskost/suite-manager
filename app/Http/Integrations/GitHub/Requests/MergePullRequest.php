<?php

namespace App\Http\Integrations\GitHub\Requests;

use App\Http\Integrations\GitHub\Data\Repository;
use Saloon\Contracts\Body\HasBody;
use Saloon\Enums\Method;
use Saloon\Http\Request;
use Saloon\Http\Response;
use Saloon\Traits\Body\HasJsonBody;

/**
 * Squash-merges a pull request, only if its last commit is still the one that
 * was checked (sha): GitHub refuses (409) when a newer commit arrived.
 */
final class MergePullRequest extends Request implements HasBody
{
    use HasJsonBody;

    protected Method $method = Method::PUT;

    public function __construct(
        private readonly Repository $repository,
        private readonly int $number,
        private readonly string $sha,
    ) {}

    public function resolveEndpoint(): string
    {
        return "{$this->repository->path()}/pulls/{$this->number}/merge";
    }

    /**
     * @return array{merge_method: string, sha: string}
     */
    protected function defaultBody(): array
    {
        return ['merge_method' => 'squash', 'sha' => $this->sha];
    }

    /**
     * The commit the merge made on the base branch.
     */
    public function createDtoFromResponse(Response $response): string
    {
        $sha = $response->json('sha');

        return is_string($sha) ? $sha : '';
    }
}
