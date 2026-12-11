<?php

namespace App\Http\Integrations\GitHub\Requests;

use App\Http\Integrations\GitHub\Data\Repository;
use App\Http\Integrations\GitHub\Data\WorkflowRun;
use Carbon\CarbonImmutable;
use Illuminate\Support\Fluent;
use Saloon\Enums\Method;
use Saloon\Http\Request;
use Saloon\Http\Response;

/**
 * Reads the state of one run.
 */
final class GetWorkflowRun extends Request
{
    protected Method $method = Method::GET;

    public function __construct(
        private readonly Repository $repository,
        private readonly int $runId,
    ) {}

    public function resolveEndpoint(): string
    {
        return "{$this->repository->path()}/actions/runs/{$this->runId}";
    }

    public function createDtoFromResponse(Response $response): WorkflowRun
    {
        $run = new Fluent($response->array());

        return new WorkflowRun(
            id: $run->integer('id'),
            name: $run->string('name')->toString(),
            status: $run->string('status')->toString(),
            conclusion: $run->filled('conclusion') ? $run->string('conclusion')->toString() : null,
            htmlUrl: $run->string('html_url')->toString(),
            createdAt: CarbonImmutable::parse($run->string('created_at')->toString()),
        );
    }
}
