<?php

namespace App\Http\Integrations\GitHub\Requests;

use App\Http\Integrations\GitHub\Data\Repository;
use App\Http\Integrations\GitHub\Data\RepositoryRun;
use Carbon\CarbonImmutable;
use Illuminate\Support\Fluent;
use Saloon\Enums\Method;
use Saloon\Http\Request;
use Saloon\Http\Response;

/**
 * The latest runs of every workflow of a repository, newest first.
 */
final class ListRepositoryRuns extends Request
{
    protected Method $method = Method::GET;

    public function __construct(
        private readonly Repository $repository,
        private readonly int $perPage = 50,
    ) {}

    public function resolveEndpoint(): string
    {
        return "{$this->repository->path()}/actions/runs";
    }

    /**
     * @return array{per_page: int}
     */
    protected function defaultQuery(): array
    {
        return ['per_page' => $this->perPage];
    }

    /**
     * @return list<RepositoryRun>
     */
    public function createDtoFromResponse(Response $response): array
    {
        $runs = $response->json('workflow_runs');

        return array_values(array_map(
            function (mixed $item): RepositoryRun {
                $run = new Fluent(is_array($item) ? $item : []);

                return new RepositoryRun(
                    id: $run->integer('id'),
                    path: $run->string('path')->toString(),
                    headBranch: $run->string('head_branch')->toString(),
                    event: $run->string('event')->toString(),
                    status: $run->string('status')->toString(),
                    conclusion: $run->filled('conclusion') ? $run->string('conclusion')->toString() : null,
                    htmlUrl: $run->string('html_url')->toString(),
                    createdAt: CarbonImmutable::parse($run->string('created_at', 'now')->toString()),
                );
            },
            is_array($runs) ? $runs : [],
        ));
    }
}
