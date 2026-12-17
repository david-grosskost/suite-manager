<?php

namespace App\Http\Integrations\GitHub\Requests;

use App\Http\Integrations\GitHub\Data\PullRequest;
use App\Http\Integrations\GitHub\Data\Repository;
use Saloon\Enums\Method;
use Saloon\Http\Request;
use Saloon\Http\Response;

/**
 * One page of the open pull requests of a repository.
 */
final class ListPullRequests extends Request
{
    public const int PER_PAGE = 100;

    protected Method $method = Method::GET;

    public function __construct(
        private readonly Repository $repository,
        private readonly int $page = 1,
        /** Only those of this branch of the repository, such as chore/init. */
        private readonly ?string $branch = null,
    ) {}

    public function resolveEndpoint(): string
    {
        return "{$this->repository->path()}/pulls";
    }

    /**
     * @return array<string, string|int>
     */
    protected function defaultQuery(): array
    {
        $query = ['state' => 'open', 'per_page' => self::PER_PAGE, 'page' => $this->page];

        if ($this->branch !== null) {
            $query['head'] = "{$this->repository->owner}:{$this->branch}";
        }

        return $query;
    }

    /**
     * @return list<PullRequest>
     */
    public function createDtoFromResponse(Response $response): array
    {
        return array_values(array_map(
            fn (mixed $item): PullRequest => PullRequest::fromGitHub(is_array($item) ? $item : []),
            $response->array(),
        ));
    }
}
