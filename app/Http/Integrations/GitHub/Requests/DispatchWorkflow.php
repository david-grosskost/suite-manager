<?php

namespace App\Http\Integrations\GitHub\Requests;

use App\Http\Integrations\GitHub\Data\DispatchedRun;
use App\Http\Integrations\GitHub\Data\Repository;
use Illuminate\Support\Fluent;
use Saloon\Contracts\Body\HasBody;
use Saloon\Enums\Method;
use Saloon\Http\Request;
use Saloon\Http\Response;
use Saloon\Traits\Body\HasJsonBody;

/**
 * Launches a workflow that has a workflow_dispatch trigger. With
 * return_run_details, GitHub answers with the run it created (since
 * February 2026), so there is no need to look for it among the runs.
 *
 * Never put a secret in the inputs: they are shown in the run's logs.
 */
final class DispatchWorkflow extends Request implements HasBody
{
    use HasJsonBody;

    protected Method $method = Method::POST;

    /**
     * @param  string  $workflow  file name in .github/workflows, such as create-demo.yml
     * @param  string  $ref  branch or tag to run the workflow from
     * @param  array<string, string|bool|int>  $inputs
     */
    public function __construct(
        private readonly Repository $repository,
        private readonly string $workflow,
        private readonly string $ref,
        private readonly array $inputs = [],
    ) {}

    public function resolveEndpoint(): string
    {
        return "{$this->repository->path()}/actions/workflows/{$this->workflow}/dispatches";
    }

    /**
     * @return array{ref: string, inputs: array<string, string|bool|int>|object, return_run_details: true}
     */
    protected function defaultBody(): array
    {
        return [
            'ref' => $this->ref,
            // An empty array would be sent as [], GitHub expects an object.
            'inputs' => $this->inputs === [] ? (object) [] : $this->inputs,
            'return_run_details' => true,
        ];
    }

    public function createDtoFromResponse(Response $response): DispatchedRun
    {
        $run = new Fluent($response->array());

        return new DispatchedRun(
            id: $run->integer('workflow_run_id'),
            htmlUrl: $run->string('html_url')->toString(),
        );
    }
}
