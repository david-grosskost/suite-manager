<?php

use App\Enums\ClientRunStatus;
use App\Enums\ClientStep;
use App\Enums\ClientStepStatus;
use App\Enums\PermissionName;
use App\Http\Integrations\GitHub\Auth\GitHubCredentials;
use App\Http\Integrations\GitHub\Requests\DeleteEnvironmentVariable;
use App\Http\Integrations\GitHub\Requests\DispatchWorkflow;
use App\Http\Integrations\GitHub\Requests\GetEnvironmentPublicKey;
use App\Http\Integrations\GitHub\Requests\GetEnvironmentSecret;
use App\Http\Integrations\GitHub\Requests\GetEnvironmentVariable;
use App\Http\Integrations\GitHub\Requests\GetFileContent;
use App\Http\Integrations\GitHub\Requests\GetLatestRelease;
use App\Http\Integrations\GitHub\Requests\GetPullRequest;
use App\Http\Integrations\GitHub\Requests\GetReleaseByTag;
use App\Http\Integrations\GitHub\Requests\GetWorkflowRun;
use App\Http\Integrations\GitHub\Requests\ListCheckRuns;
use App\Http\Integrations\GitHub\Requests\ListDeployments;
use App\Http\Integrations\GitHub\Requests\ListInstallationRepositories;
use App\Http\Integrations\GitHub\Requests\ListPullRequests;
use App\Http\Integrations\GitHub\Requests\ListRunJobs;
use App\Http\Integrations\GitHub\Requests\ListWorkflowRuns;
use App\Http\Integrations\GitHub\Requests\MergePullRequest;
use App\Http\Integrations\GitHub\Requests\PutEnvironmentSecret;
use App\Http\Integrations\GitHub\Requests\SaveEnvironmentVariable;
use App\Jobs\PrepareClient;
use App\Models\Client;
use App\Models\ClientSnapshot;
use App\Models\Demo;
use App\Models\Server;
use App\Models\User;
use App\Support\Clients\HostResolver;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Inertia\Testing\AssertableInertia as Assert;
use Saloon\Http\Faking\MockClient;
use Saloon\Http\Faking\MockResponse;
use Saloon\Http\PendingRequest;
use Tests\Fakes\FakeGitHubCredentials;
use Tests\Fakes\FakeHostResolver;

/*
 * Lot 7: the steps release (the version 1.0.0: its pull request merged when
 * green, then its Release run and the image) and promote (Passer en prod on
 * the tag, two approvals never given here), the e-mail server of a client's
 * production, and the client's name. GitHub is a MockClient whose answers each
 * test sets in $this->gitHub.
 */

beforeEach(function (): void {
    $this->app->instance(GitHubCredentials::class, new FakeGitHubCredentials);
    $this->app->instance(HostResolver::class, new FakeHostResolver);
    config(['services.github.owner' => 'example', 'demos.domain' => 'example.com']);

    $this->admin = User::factory()->administrator()->create();
    $this->demoServer = Server::factory()->create(['name' => 'vps-demo', 'host' => 'demo.example.com', 'ssh_host_key' => 'ssh-ed25519 AAAAdemo']);
    $production = Server::factory()->create(['name' => 'vps-prod', 'host' => 'prod.example.com', 'hosts_production' => true, 'ssh_host_key' => 'ssh-ed25519 AAAAprod']);
    $staging = Server::factory()->create(['host' => 'staging.example.com', 'hosts_staging' => true, 'ssh_host_key' => 'ssh-ed25519 AAAAstaging']);
    $this->demo = Demo::factory()->ready()->create([
        'client_name' => 'Atelier Martin', 'slug' => 'atelier-martin', 'server_id' => $this->demoServer->id, 'user_id' => $this->admin->id,
    ]);

    $done = ['status' => 'done', 'started_at' => null, 'completed_at' => null];
    $this->client = Client::factory()->create([
        'name' => 'Atelier Martin',
        'demo_id' => $this->demo->id,
        'production_server_id' => $production->id,
        'staging_server_id' => $staging->id,
        'user_id' => $this->admin->id,
        'step' => ClientStep::Release,
        'steps' => ['repository' => $done, 'settings' => $done, 'key' => $done, 'init' => $done],
        'key_authorized_at' => now(),
    ]);

    $this->gitHub = (object) [
        'pullRequests' => [],
        'checks' => [],
        'released' => false,
        'releaseRuns' => [],
        'runs' => [],
        'jobs' => [],
        'nextRun' => 900,
        'variables' => [],
        'secretAt' => null,
    ];
    $state = $this->gitHub;
    $this->environmentBox = sodium_crypto_box_keypair();

    $this->mock = MockClient::global([
        ListPullRequests::class => fn (): MockResponse => MockResponse::make($state->pullRequests),
        GetPullRequest::class => fn (): MockResponse => MockResponse::make([...$state->pullRequests[0], 'mergeable_state' => 'clean']),
        ListCheckRuns::class => fn (): MockResponse => MockResponse::make(['total_count' => count($state->checks), 'check_runs' => $state->checks]),
        MergePullRequest::class => function () use ($state): MockResponse {
            $state->pullRequests = [];
            $state->releaseRuns = [['status' => 'in_progress', 'conclusion' => null]];

            return MockResponse::make(['merged' => true, 'sha' => 'release-merge-sha']);
        },
        ListWorkflowRuns::class => fn (): MockResponse => MockResponse::make(['total_count' => count($state->releaseRuns), 'workflow_runs' => array_map(
            fn (array $run): array => [
                'id' => 800, 'path' => '.github/workflows/release.yml', 'head_branch' => 'main', 'event' => 'push',
                'html_url' => 'https://github.com/example/suitecrm-client-atelier-martin/actions/runs/800', 'created_at' => '2026-12-19T09:00:00Z', ...$run,
            ],
            $state->releaseRuns,
        )]),
        GetReleaseByTag::class => fn (): MockResponse => $state->released
            ? MockResponse::make(['tag_name' => 'v1.0.0', 'published_at' => '2026-12-19T09:05:00Z'])
            : MockResponse::make(['message' => 'Not Found'], 404),
        DispatchWorkflow::class => function () use ($state): MockResponse {
            $id = $state->nextRun++;
            $state->runs[$id] = ['queued', null];
            $state->jobs[$id] = [];

            return MockResponse::make(['workflow_run_id' => $id, 'html_url' => "https://github.com/example/suitecrm-client-atelier-martin/actions/runs/{$id}"]);
        },
        GetWorkflowRun::class => function (PendingRequest $request) use ($state): MockResponse {
            $id = (int) basename($request->getUrl());
            [$status, $conclusion] = $state->runs[$id];

            return MockResponse::make([
                'id' => $id, 'name' => 'Passer en prod', 'status' => $status, 'conclusion' => $conclusion,
                'html_url' => "https://github.com/example/runs/{$id}", 'created_at' => '2026-12-19T10:00:00Z',
            ]);
        },
        ListRunJobs::class => function (PendingRequest $request) use ($state): MockResponse {
            $id = (int) explode('/', $request->getUrl())[8];

            return MockResponse::make(['total_count' => count($state->jobs[$id]), 'jobs' => $state->jobs[$id]]);
        },
        // The e-mail server, environment production.
        GetEnvironmentVariable::class => function (PendingRequest $request) use ($state): MockResponse {
            $name = basename($request->getUrl());

            return isset($state->variables[$name])
                ? MockResponse::make(['name' => $name, 'value' => $state->variables[$name]])
                : MockResponse::make(['message' => 'Not Found'], 404);
        },
        SaveEnvironmentVariable::class => MockResponse::make([], 201),
        DeleteEnvironmentVariable::class => MockResponse::make(['message' => 'Not Found'], 404),
        GetEnvironmentSecret::class => fn (): MockResponse => $state->secretAt !== null
            ? MockResponse::make(['name' => 'SMTP_PASSWORD', 'updated_at' => $state->secretAt])
            : MockResponse::make(['message' => 'Not Found'], 404),
        GetEnvironmentPublicKey::class => MockResponse::make(['key_id' => 'env-key', 'key' => base64_encode(sodium_crypto_box_publickey($this->environmentBox))]),
        PutEnvironmentSecret::class => MockResponse::make([], 201),
        // The client as the list reads it.
        ListInstallationRepositories::class => MockResponse::make(['total_count' => 1, 'repositories' => [[
            'name' => 'suitecrm-client-atelier-martin', 'archived' => false, 'owner' => ['login' => 'example'],
            'html_url' => 'https://github.com/example/suitecrm-client-atelier-martin',
        ]]]),
        ListDeployments::class => MockResponse::make([]),
        GetLatestRelease::class => MockResponse::make(['tag_name' => 'v1.0.0', 'published_at' => '2026-12-19T09:05:00Z']),
        GetFileContent::class => MockResponse::make(['content' => base64_encode("# SuiteCRM de Atelier Martin\n")]),
    ]);
});

afterEach(function (): void {
    MockClient::destroyGlobal();
});

function prepareAgain(Client $client): Client
{
    app()->call([new PrepareClient($client), 'handle']);

    return $client->refresh();
}

/**
 * @param  class-string  $class
 * @return list<array{url: string, body: array<string, mixed>}>
 */
function sentRequestsOf(MockClient $gitHub, string $class): array
{
    $sent = [];

    foreach ($gitHub->getRecordedResponses() as $response) {
        $pending = $response->getPendingRequest();

        if ($pending->getRequest() instanceof $class) {
            $body = $pending->body()?->all();
            $sent[] = ['url' => $pending->getUrl(), 'body' => is_array($body) ? $body : []];
        }
    }

    return $sent;
}

function releasePullRequest(string $version = '1.0.0'): array
{
    return [
        'number' => 2, 'title' => "chore(main): release {$version}", 'body' => '', 'user' => ['login' => 'suite-manager[bot]'],
        'head' => ['sha' => 'release-sha', 'ref' => 'release-please--branches--main'],
        'html_url' => 'https://github.com/example/suitecrm-client-atelier-martin/pull/2',
    ];
}

/**
 * The jobs of a promote.yml run: deploy, then promote with the steps it reached.
 *
 * @param  list<string>  $promoteSteps  steps of the job promote that ran
 */
function promoteJobs(string $deploy, ?string $promote = null, array $promoteSteps = [], ?string $failedStep = null): array
{
    [$deployStatus, $deployConclusion] = $deploy === 'success' ? ['completed', 'success'] : [$deploy === 'failure' ? 'completed' : $deploy, $deploy === 'failure' ? 'failure' : null];
    $jobs = [['id' => 1, 'name' => 'deploy / deploy', 'status' => $deployStatus, 'conclusion' => $deployConclusion, 'steps' => []]];

    if ($promote !== null) {
        $steps = [];
        foreach (['Check the settings', 'Capture demo-atelier-martin', "Back up the production's server", 'Restore into atelier-martin', 'Smoke test', 'Summary'] as $number => $name) {
            $ran = in_array($name, $promoteSteps, true);
            $steps[] = [
                'number' => $number + 1, 'name' => $name, 'status' => 'completed',
                'conclusion' => $ran ? ($name === $failedStep ? 'failure' : 'success') : 'skipped',
            ];
        }
        $jobs[] = [
            'id' => 2, 'name' => 'promote / promote', 'status' => $promote === 'waiting' ? 'waiting' : 'completed',
            'conclusion' => $promote === 'waiting' ? null : $promote, 'steps' => $steps,
        ];
    }

    return $jobs;
}

describe('the step release', function (): void {
    it('merges the pull request of the version 1.0.0 once every check is green, then waits for its run', function (): void {
        $this->gitHub->pullRequests = [releasePullRequest()];
        $this->gitHub->checks = [['name' => 'checks / quality', 'status' => 'in_progress', 'conclusion' => null]];

        $client = prepareAgain($this->client);

        expect(sentRequestsOf($this->mock, MergePullRequest::class))->toBe([])
            ->and($client->pull_request_url)->toBe('https://github.com/example/suitecrm-client-atelier-martin/pull/2')
            ->and($client->stepStatus(ClientStep::Release))->toBe(ClientStepStatus::Running);

        $this->gitHub->checks = [['name' => 'checks / quality', 'status' => 'completed', 'conclusion' => 'success']];
        $client = prepareAgain($client);

        $merged = sentRequestsOf($this->mock, MergePullRequest::class);
        expect($merged)->toHaveCount(1)
            ->and($merged[0]['url'])->toEndWith('/pulls/2/merge')
            ->and($merged[0]['body'])->toBe(['merge_method' => 'squash', 'sha' => 'release-sha'])
            ->and($client->release_sha)->toBe('release-merge-sha')
            // The run of the merge: the tag, the release, the image.
            ->and($client->run_status)->toBe(ClientRunStatus::InProgress)
            ->and($client->run_url)->toBe('https://github.com/example/suitecrm-client-atelier-martin/actions/runs/800')
            ->and(collect($this->mock->getRecordedResponses())
                ->map(fn ($response) => $response->getPendingRequest())
                ->filter(fn ($pending): bool => $pending->getRequest() instanceof ListWorkflowRuns)
                ->last()?->query()->get('head_sha'))->toBe('release-merge-sha')
            ->and($client->step)->toBe(ClientStep::Release);
    });

    it('waits for the run that replaces a cancelled one, and reads the latest only', function (): void {
        // Opened then labelled by release-please: GitHub starts the CI twice on
        // the same commit, the second run cancelling the first.
        $cancelled = ['id' => 10, 'name' => 'regression / regression', 'status' => 'completed', 'conclusion' => 'cancelled', 'completed_at' => now()->subSeconds(5)->toIso8601String()];
        $this->gitHub->pullRequests = [releasePullRequest()];
        $this->gitHub->checks = [$cancelled];

        $client = prepareAgain($this->client);

        expect(sentRequestsOf($this->mock, MergePullRequest::class))->toBe([])
            ->and($client->hasFailed())->toBeFalse();

        $this->gitHub->checks = [['id' => 11, 'name' => 'regression / regression', 'status' => 'in_progress', 'conclusion' => null], $cancelled];
        $client = prepareAgain($client);

        expect(sentRequestsOf($this->mock, MergePullRequest::class))->toBe([])
            ->and($client->hasFailed())->toBeFalse();

        $this->travel(10)->minutes();
        $this->gitHub->checks = [['id' => 11, 'name' => 'regression / regression', 'status' => 'completed', 'conclusion' => 'success', 'completed_at' => now()->toIso8601String()], $cancelled];
        prepareAgain($client);

        expect(sentRequestsOf($this->mock, MergePullRequest::class))->toHaveCount(1);
    });

    it('does not merge it while a check is red', function (): void {
        $this->gitHub->pullRequests = [releasePullRequest()];
        $this->gitHub->checks = [['name' => 'checks / quality', 'status' => 'completed', 'conclusion' => 'failure']];

        $client = prepareAgain($this->client);

        expect(sentRequestsOf($this->mock, MergePullRequest::class))->toBe([])
            ->and($client->hasFailed())->toBeTrue()
            ->and($client->canRetry())->toBeTrue()
            ->and($client->failure)->toContain('de la version 1.0.0')->toContain('checks / quality (failure)');
    });

    it('merges the first version only', function (): void {
        $this->gitHub->pullRequests = [releasePullRequest('1.1.0')];

        $client = prepareAgain($this->client);

        expect(sentRequestsOf($this->mock, MergePullRequest::class))->toBe([])
            ->and($client->failure)->toContain('chore(main): release 1.1.0');
    });

    it('waits for the release and its image, then launches Passer en prod', function (): void {
        $this->client->update(['release_sha' => 'release-merge-sha']);
        $this->gitHub->releaseRuns = [['status' => 'in_progress', 'conclusion' => null]];

        $client = prepareAgain($this->client);
        expect($client->step)->toBe(ClientStep::Release);

        $this->gitHub->releaseRuns = [['status' => 'completed', 'conclusion' => 'success']];
        $this->gitHub->released = true;
        $client = prepareAgain($client);

        expect($client->stepStatus(ClientStep::Release))->toBe(ClientStepStatus::Done)
            ->and($client->step)->toBe(ClientStep::Promote);
    });

    it('fails with the run\'s link when the image is refused, and reads the run again on « Relancer »', function (): void {
        $this->client->update(['release_sha' => 'release-merge-sha']);
        $this->gitHub->releaseRuns = [['status' => 'completed', 'conclusion' => 'failure']];

        $client = prepareAgain($this->client);

        expect($client->hasFailed())->toBeTrue()
            ->and($client->failure)->toContain('La version 1.0.0 n’a pas abouti')
            ->and($client->run_url)->toBe('https://github.com/example/suitecrm-client-atelier-martin/actions/runs/800');

        // Run again in GitHub (Re-run failed jobs): « Relancer » reads it, merges nothing again.
        Queue::fake();
        $this->gitHub->releaseRuns = [['status' => 'completed', 'conclusion' => 'success']];
        $this->gitHub->released = true;
        $this->actingAs($this->admin)->post(route('clients.retry', $client));
        Queue::assertPushed(PrepareClient::class);
        $client = prepareAgain($client);

        expect($client->step)->toBe(ClientStep::Promote)
            ->and(sentRequestsOf($this->mock, MergePullRequest::class))->toBe([]);
    });
});

describe('the step promote', function (): void {
    beforeEach(function (): void {
        $done = ['status' => 'done', 'started_at' => null, 'completed_at' => null];
        $this->client->update(['step' => ClientStep::Promote, 'steps' => [...$this->client->steps, 'release' => $done]]);
        $this->gitHub->released = true;
    });

    it('launches Passer en prod on the tag v1.0.0, with the demo and its server', function (): void {
        $client = prepareAgain($this->client);

        $dispatched = sentRequestsOf($this->mock, DispatchWorkflow::class);
        expect($dispatched)->toHaveCount(1)
            ->and($dispatched[0]['url'])->toEndWith('/repos/example/suitecrm-client-atelier-martin/actions/workflows/promote.yml/dispatches')
            ->and($dispatched[0]['body']['ref'])->toBe('v1.0.0')
            ->and($dispatched[0]['body']['inputs'])->toBe([
                'demo' => 'atelier-martin',
                'confirm' => 'atelier-martin',
                'demo_host' => 'demo.example.com',
                'demo_host_key' => 'ssh-ed25519 AAAAdemo',
            ])
            ->and($client->run_status)->toBe(ClientRunStatus::Queued)
            ->and($client->promote_stage)->toBe(1);
    });

    it('shows which of its two jobs waits for the approval, and never approves', function (): void {
        $client = prepareAgain($this->client);

        $this->gitHub->runs[900] = ['waiting', null];
        $this->gitHub->jobs[900] = promoteJobs('waiting');
        $client = prepareAgain($client);

        $this->actingAs($this->admin)->get(route('clients.show', 'atelier-martin'))
            ->assertInertia(fn (Assert $page) => $page
                ->component('Clients/Creation')
                ->where('client.promote_stage', '1/2 : déploiement de la prod')
                ->where('client.waiting_approval', true)
                ->where('client.run_url', 'https://github.com/example/runs/900'));

        $this->gitHub->jobs[900] = promoteJobs('success', 'waiting');
        $client = prepareAgain($client);

        $this->actingAs($this->admin)->get(route('clients.show', 'atelier-martin'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('client.promote_stage', '2/2 : reprise de la démo')
                ->where('client.waiting_approval', true));

        // Only reads: no request of the suite-manager answers a pending deployment.
        $methods = collect($this->mock->getRecordedResponses())
            ->map(fn ($response): string => $response->getPendingRequest()->getMethod()->value.' '.$response->getPendingRequest()->getUrl())
            ->filter(fn (string $request): bool => str_contains($request, 'pending_deployments'));
        expect($methods)->toBeEmpty()
            ->and($client->stepStatus(ClientStep::Promote))->toBe(ClientStepStatus::Running);
    });

    it('reaches done once promoted: the demo marked, the client read at once', function (): void {
        $client = prepareAgain($this->client);
        $this->gitHub->runs[900] = ['completed', 'success'];
        $this->gitHub->jobs[900] = promoteJobs('success', 'success', ['Check the settings', 'Capture demo-atelier-martin', "Back up the production's server", 'Restore into atelier-martin', 'Smoke test', 'Summary']);

        $client = prepareAgain($client);

        expect($client->step)->toBe(ClientStep::Done)
            ->and($client->promoted_at)->not->toBeNull()
            ->and($client->isInCreation())->toBeFalse()
            ->and($this->demo->refresh()->promoted_at)->not->toBeNull()
            ->and($this->demo->exists)->toBeTrue()
            ->and(ClientSnapshot::query()->where('repository', 'suitecrm-client-atelier-martin')->value('latest_release'))->toBe('v1.0.0');

        // The client's page now: where its production is, and the administrator's password.
        $this->actingAs($this->admin)->get(route('clients.show', 'atelier-martin'))
            ->assertInertia(fn (Assert $page) => $page
                ->component('Clients/Show')
                ->where('client.name', 'Atelier Martin')
                ->where('promotion.server', 'vps-prod')
                ->where('promotion.path', '/srv/suitecrm/atelier-martin/.env.local')
                ->where('promotion.demo', 'demo-atelier-martin'));

        // Its demo offers « Passer en prod » no more.
        $this->actingAs($this->admin)->get(route('demos.show', $this->demo))
            ->assertInertia(fn (Assert $page) => $page->where('demo.can.promote', false)->whereNot('demo.promoted_at', null));
    });

    it('offers « Relancer » after a failure before the demo\'s restore', function (): void {
        $client = prepareAgain($this->client);
        $this->gitHub->runs[900] = ['completed', 'failure'];
        $this->gitHub->jobs[900] = promoteJobs('success', 'failure', ['Check the settings', 'Capture demo-atelier-martin'], 'Capture demo-atelier-martin');

        $client = prepareAgain($client);

        expect($client->hasFailed())->toBeTrue()
            ->and($client->canRetry())->toBeTrue()
            ->and($client->failure)->toContain('2/2 : reprise de la démo')->toContain('avant la reprise');

        $client = tap($client, fn () => $this->actingAs($this->admin)->post(route('clients.retry', $client)))->refresh();

        expect(sentRequestsOf($this->mock, DispatchWorkflow::class))->toHaveCount(2)
            ->and($client->run_url)->toBe('https://github.com/example/suitecrm-client-atelier-martin/actions/runs/901');
    });

    it('offers « Relancer » when the production\'s deployment failed', function (): void {
        $client = prepareAgain($this->client);
        $this->gitHub->runs[900] = ['completed', 'failure'];
        $this->gitHub->jobs[900] = promoteJobs('failure');

        $client = prepareAgain($client);

        expect($client->canRetry())->toBeTrue()
            ->and($client->failure)->toContain('1/2 : déploiement de la prod');
    });

    it('leaves to an administrator a failure once the restore began', function (): void {
        $client = prepareAgain($this->client);
        $this->gitHub->runs[900] = ['completed', 'failure'];
        $this->gitHub->jobs[900] = promoteJobs('success', 'failure', ['Check the settings', 'Capture demo-atelier-martin', "Back up the production's server", 'Restore into atelier-martin', 'Smoke test'], 'Smoke test');

        $client = prepareAgain($client);

        expect($client->hasFailed())->toBeTrue()
            ->and($client->canRetry())->toBeFalse()
            ->and($client->failure)->toContain('à reprendre par un administrateur');

        $this->actingAs($this->admin)->get(route('clients.show', 'atelier-martin'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('client.admin_needed', true)
                ->where('client.can.retry', false));

        Queue::fake();
        $this->actingAs($this->admin)->post(route('clients.retry', $client));
        Queue::assertNothingPushed();
    });
});

describe('the e-mail server of a production', function (): void {
    beforeEach(function (): void {
        $this->client->update(['step' => ClientStep::Done, 'promoted_at' => now()]);
        ClientSnapshot::factory()->create(['repository' => 'suitecrm-client-atelier-martin']);
    });

    it('sets the SMTP_* variables and seals the password into the environment production', function (): void {
        $this->actingAs($this->admin)->put(route('clients.mail.update', 'atelier-martin'), [
            'host' => 'smtp.example.org', 'port' => 587, 'security' => 'tls', 'user' => 'crm@atelier-martin.fr',
            'from_address' => 'crm@atelier-martin.fr', 'from_name' => 'Atelier Martin', 'password' => 'not-a-real-password',
        ])->assertRedirect(route('clients.show', 'atelier-martin'))->assertSessionHasNoErrors();

        $variables = collect(sentRequestsOf($this->mock, SaveEnvironmentVariable::class));
        expect($variables->pluck('url')->every(fn (string $url): bool => str_contains($url, '/environments/production/variables')))->toBeTrue()
            ->and($variables->pluck('body.value', 'body.name')->all())->toBe([
                'SMTP_HOST' => 'smtp.example.org', 'SMTP_PORT' => '587', 'SMTP_SECURITY' => 'tls', 'SMTP_USER' => 'crm@atelier-martin.fr',
                'SMTP_FROM_ADDRESS' => 'crm@atelier-martin.fr', 'SMTP_FROM_NAME' => 'Atelier Martin',
            ]);

        $secret = sentRequestsOf($this->mock, PutEnvironmentSecret::class);
        expect($secret)->toHaveCount(1)
            ->and($secret[0]['url'])->toEndWith('/environments/production/secrets/SMTP_PASSWORD')
            ->and($secret[0]['body']['key_id'])->toBe('env-key')
            ->and(sodium_crypto_box_seal_open(base64_decode($secret[0]['body']['encrypted_value']), $this->environmentBox))->toBe('not-a-real-password')
            ->and(json_encode(DB::table('clients')->get()))->not->toContain('not-a-real-password');
    });

    it('never sends the password back: only when it was set', function (): void {
        $this->gitHub->variables = ['SMTP_HOST' => 'smtp.example.org', 'SMTP_USER' => 'crm@atelier-martin.fr', 'SMTP_FROM_ADDRESS' => 'crm@atelier-martin.fr'];
        $this->gitHub->secretAt = '2026-12-19T11:00:00Z';

        $this->actingAs($this->admin)->get(route('clients.mail.edit', 'atelier-martin'))
            ->assertInertia(fn (Assert $page) => $page
                ->component('Clients/Mail')
                ->where('settings.host', 'smtp.example.org')
                ->where('settings.port', 587)
                ->where('settings.password_set_at', '2026-12-19T11:00:00+00:00')
                ->missing('settings.password'));

        // Left empty: the password set stays, nothing is written over it.
        $this->actingAs($this->admin)->put(route('clients.mail.update', 'atelier-martin'), [
            'host' => 'smtp.example.org', 'port' => 465, 'security' => 'ssl', 'user' => 'crm@atelier-martin.fr',
            'from_address' => 'crm@atelier-martin.fr', 'password' => '',
        ])->assertSessionHasNoErrors();

        expect(sentRequestsOf($this->mock, PutEnvironmentSecret::class))->toBe([])
            ->and(collect(sentRequestsOf($this->mock, DeleteEnvironmentVariable::class))->pluck('url')->map(fn (string $url): string => basename($url))->all())->toBe(['SMTP_FROM_NAME']);
    });

    it('asks a password with a user when none is set, and checks the values as deploy.yml', function (): void {
        $this->actingAs($this->admin)->put(route('clients.mail.update', 'atelier-martin'), [
            'host' => 'smtp.example.org', 'port' => 587, 'security' => 'tls', 'user' => 'crm', 'from_address' => 'crm@atelier-martin.fr',
        ])->assertSessionHasErrors('password');

        $this->actingAs($this->admin)->put(route('clients.mail.update', 'atelier-martin'), [
            'host' => 'smtp example', 'port' => 5, 'security' => 'starttls', 'from_address' => 'nobody',
        ])->assertSessionHasErrors(['host', 'port', 'security', 'from_address']);

        expect(sentRequestsOf($this->mock, SaveEnvironmentVariable::class))->toBe([]);
    });

    it('is refused without the permission clients.mail', function (): void {
        $salesperson = User::factory()->withPermissions(PermissionName::ViewClients)->create();

        $this->actingAs($salesperson)->get(route('clients.mail.edit', 'atelier-martin'))->assertForbidden();
        $this->actingAs($salesperson)->put(route('clients.mail.update', 'atelier-martin'), [
            'host' => 'smtp.example.org', 'port' => 587, 'security' => 'tls', 'from_address' => 'crm@atelier-martin.fr',
        ])->assertForbidden();
        $this->actingAs($salesperson)->get(route('clients.show', 'atelier-martin'))
            ->assertInertia(fn (Assert $page) => $page->where('can.mail', false)->where('mail', null));

        expect(sentRequestsOf($this->mock, SaveEnvironmentVariable::class))->toBe([]);
    });
});
