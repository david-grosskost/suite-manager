<?php

use App\Actions\GitHub\GetWorkflowRunProgress;
use App\Actions\GitHub\LaunchWorkflow;
use App\Http\Integrations\GitHub\Auth\PersonalAccessToken;
use App\Http\Integrations\GitHub\Data\Repository;
use App\Http\Integrations\GitHub\GitHubConnector;
use App\Http\Integrations\GitHub\Requests\DispatchWorkflow;
use App\Http\Integrations\GitHub\Requests\GetWorkflowRun;
use App\Http\Integrations\GitHub\Requests\ListRunJobs;
use Saloon\Exceptions\Request\RequestException;
use Saloon\Http\Faking\MockClient;
use Saloon\Http\Faking\MockResponse;

/*
 * The GitHub connector and the actions that launch and follow a workflow,
 * against MockClient responses shaped like GitHub's (no network).
 */

function github(MockClient $mockClient): GitHubConnector
{
    return (new GitHubConnector(new PersonalAccessToken('test-token')))->withMockClient($mockClient);
}

function core(): Repository
{
    return new Repository('david-grosskost', 'suitecrm-core');
}

it('launches a workflow and returns the run GitHub created', function () {
    $mockClient = new MockClient([
        DispatchWorkflow::class => MockResponse::make([
            'workflow_run_id' => 4242,
            'run_url' => 'https://api.github.com/repos/david-grosskost/suitecrm-core/actions/runs/4242',
            'html_url' => 'https://github.com/david-grosskost/suitecrm-core/actions/runs/4242',
        ]),
    ]);

    $run = (new LaunchWorkflow(github($mockClient)))
        ->handle(core(), 'create-demo.yml', 'main', ['client' => 'cyclo-simon', 'logo_check' => true]);

    expect($run->id)->toBe(4242)
        ->and($run->htmlUrl)->toBe('https://github.com/david-grosskost/suitecrm-core/actions/runs/4242');

    $mockClient->assertSent(function (DispatchWorkflow $request, $response): bool {
        $pending = $response->getPendingRequest();

        return $pending->getUrl() === 'https://api.github.com/repos/david-grosskost/suitecrm-core/actions/workflows/create-demo.yml/dispatches'
            && $pending->getMethod()->value === 'POST'
            && $pending->headers()->get('Authorization') === 'Bearer test-token'
            && $pending->headers()->get('X-GitHub-Api-Version') === '2022-11-28'
            && $pending->body()?->all() === [
                'ref' => 'main',
                'inputs' => ['client' => 'cyclo-simon', 'logo_check' => true],
                'return_run_details' => true,
            ];
    });
});

it('sends empty inputs as a JSON object, as GitHub expects', function () {
    $mockClient = new MockClient([
        DispatchWorkflow::class => MockResponse::make(['workflow_run_id' => 1, 'html_url' => 'https://github.com/x']),
    ]);

    (new LaunchWorkflow(github($mockClient)))->handle(core(), 'check.yml');

    $mockClient->assertSent(
        fn (DispatchWorkflow $request, $response): bool => str_contains((string) $response->getPendingRequest()->body(), '"inputs":{}'),
    );
});

it('reads a run with the steps of its jobs', function () {
    $mockClient = new MockClient([
        GetWorkflowRun::class => MockResponse::make([
            'id' => 4242,
            'name' => 'Créer une démo',
            'status' => 'in_progress',
            'conclusion' => null,
            'html_url' => 'https://github.com/david-grosskost/suitecrm-core/actions/runs/4242',
            'created_at' => '2026-12-11T09:30:00Z',
        ]),
        ListRunJobs::class => MockResponse::make([
            'total_count' => 1,
            'jobs' => [[
                'id' => 99,
                'name' => 'deploy',
                'status' => 'in_progress',
                'conclusion' => null,
                'steps' => [
                    ['number' => 1, 'name' => 'Set up job', 'status' => 'completed', 'conclusion' => 'success'],
                    ['number' => 2, 'name' => 'Déployer la démo', 'status' => 'in_progress', 'conclusion' => null],
                ],
            ]],
        ]),
    ]);

    $progress = (new GetWorkflowRunProgress(github($mockClient)))->handle(core(), 4242);

    expect($progress->run->name)->toBe('Créer une démo')
        ->and($progress->run->isCompleted())->toBeFalse()
        ->and($progress->run->conclusion)->toBeNull()
        ->and($progress->run->createdAt->toIso8601ZuluString())->toBe('2026-12-11T09:30:00Z')
        ->and($progress->jobs)->toHaveCount(1)
        ->and($progress->jobs[0]->name)->toBe('deploy')
        ->and($progress->jobs[0]->steps[1]->name)->toBe('Déployer la démo')
        ->and($progress->jobs[0]->steps[0]->conclusion)->toBe('success')
        ->and($progress->jobs[0]->steps[1]->conclusion)->toBeNull();

    $mockClient->assertSent(
        fn (ListRunJobs $request, $response): bool => $response->getPendingRequest()->getUrl() === 'https://api.github.com/repos/david-grosskost/suitecrm-core/actions/runs/4242/jobs',
    );
});

it('tells a finished run that succeeded', function () {
    $mockClient = new MockClient([
        GetWorkflowRun::class => MockResponse::make([
            'id' => 7, 'name' => 'Check', 'status' => 'completed', 'conclusion' => 'success',
            'html_url' => 'https://github.com/x', 'created_at' => '2026-12-11T09:30:00Z',
        ]),
        ListRunJobs::class => MockResponse::make(['total_count' => 0, 'jobs' => []]),
    ]);

    $progress = (new GetWorkflowRunProgress(github($mockClient)))->handle(core(), 7);

    expect($progress->run->isCompleted())->toBeTrue()
        ->and($progress->run->succeeded())->toBeTrue()
        ->and($progress->jobs)->toBe([]);
});

it('throws when GitHub refuses the request', function () {
    $mockClient = new MockClient([
        DispatchWorkflow::class => MockResponse::make(['message' => 'Resource not accessible by personal access token'], 403),
    ]);

    (new LaunchWorkflow(github($mockClient)))->handle(core(), 'create-demo.yml');
})->throws(RequestException::class);

it('refuses to call GitHub without a token', function () {
    (new PersonalAccessToken(null))->token();
})->throws(RuntimeException::class, 'GITHUB_TOKEN');
