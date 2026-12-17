<?php

namespace App\Http\Integrations\GitHub\Requests;

use App\Http\Integrations\GitHub\Data\Repository;
use App\Http\Integrations\GitHub\Data\RepositoryRun;
use Saloon\Enums\Method;
use Saloon\Http\Request;
use Saloon\Http\Response;

/**
 * The runs of one workflow of a repository, newest first: those of a commit
 * (head_sha), or of a branch.
 */
final class ListWorkflowRuns extends Request
{
    protected Method $method = Method::GET;

    public function __construct(
        private readonly Repository $repository,
        private readonly string $workflow,
        private readonly ?string $headSha = null,
        private readonly ?string $branch = null,
    ) {}

    public function resolveEndpoint(): string
    {
        return "{$this->repository->path()}/actions/workflows/{$this->workflow}/runs";
    }

    /**
     * @return array<string, string|int>
     */
    protected function defaultQuery(): array
    {
        return array_filter([
            'per_page' => 10,
            'head_sha' => $this->headSha,
            'branch' => $this->branch,
        ], fn (string|int|null $value): bool => $value !== null);
    }

    /**
     * @return list<RepositoryRun>
     */
    public function createDtoFromResponse(Response $response): array
    {
        return (new ListRepositoryRuns($this->repository))->createDtoFromResponse($response);
    }
}
