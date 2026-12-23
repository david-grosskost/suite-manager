<?php

use App\Actions\Clients\RefreshClientRun;
use App\Actions\Clients\RefreshClientSnapshots;
use App\Enums\ClientAction;
use App\Enums\ClientRunStatus;
use App\Enums\ClientStep;
use App\Enums\PermissionName;
use App\Http\Integrations\GitHub\Auth\GitHubCredentials;
use App\Http\Integrations\GitHub\Requests\DispatchWorkflow;
use App\Http\Integrations\GitHub\Requests\GetEnvironmentVariable;
use App\Http\Integrations\GitHub\Requests\GetFileContent;
use App\Http\Integrations\GitHub\Requests\GetLatestRelease;
use App\Http\Integrations\GitHub\Requests\GetWorkflowRun;
use App\Http\Integrations\GitHub\Requests\ListDeployments;
use App\Http\Integrations\GitHub\Requests\ListEnvironmentVariables;
use App\Http\Integrations\GitHub\Requests\ListInstallationRepositories;
use App\Http\Integrations\GitHub\Requests\ListReleases;
use App\Http\Integrations\GitHub\Requests\ListRepositoryRuns;
use App\Jobs\FollowClientRun;
use App\Models\Client;
use App\Models\ClientRun;
use App\Models\ClientSnapshot;
use App\Models\Extension;
use App\Models\User;
use App\Support\Clients\HostResolver;
use Illuminate\Support\Facades\Queue;
use Inertia\Testing\AssertableInertia as Assert;
use Saloon\Http\Faking\MockClient;
use Saloon\Http\Faking\MockResponse;
use Tests\Fakes\FakeGitHubCredentials;
use Tests\Fakes\FakeHostResolver;

/*
 * The actions on a client (deploy, staging, extensions): launched in the
 * client's repository with the right ref and inputs, refused when they should
 * be, then followed until the end. GitHub is a MockClient.
 */

beforeEach(function (): void {
    Queue::fake();
    $this->app->instance(GitHubCredentials::class, new FakeGitHubCredentials);
    $this->app->instance(HostResolver::class, new FakeHostResolver);
    $this->admin = User::factory()->administrator()->create(['first_name' => 'Alice', 'last_name' => 'Admin']);
});

afterEach(function (): void {
    MockClient::destroyGlobal();
});

/**
 * GitHub with one client, acme: releases v0.2.0 and v0.1.0, never deployed;
 * a dispatch answers with run 77.
 *
 * @param  array<class-string, mixed>  $responses  replaces some answers
 */
function fakeClientGitHub(array $responses = []): MockClient
{
    $gitHub = MockClient::global([
        ListInstallationRepositories::class => MockResponse::make([
            'total_count' => 1,
            'repositories' => [[
                'name' => 'suitecrm-client-acme',
                'archived' => false,
                'owner' => ['login' => 'example'],
                'html_url' => 'https://github.com/example/suitecrm-client-acme',
            ]],
        ]),
        ListDeployments::class => MockResponse::make([]),
        GetEnvironmentVariable::class => MockResponse::make(['message' => 'Not Found'], 404),
        ListEnvironmentVariables::class => MockResponse::make(['total_count' => 0, 'variables' => []]),
        GetLatestRelease::class => MockResponse::make(['tag_name' => 'v0.2.0', 'published_at' => '2026-12-15T12:00:00Z']),
        GetFileContent::class => MockResponse::make(['message' => 'Not Found'], 404),
        ListReleases::class => MockResponse::make([
            ['tag_name' => 'v0.2.0', 'published_at' => '2026-12-15T12:00:00Z', 'html_url' => 'https://github.com/example/suitecrm-client-acme/releases/tag/v0.2.0', 'draft' => false],
            ['tag_name' => 'v0.1.0', 'published_at' => '2026-12-01T12:00:00Z', 'html_url' => 'https://github.com/example/suitecrm-client-acme/releases/tag/v0.1.0', 'draft' => false],
            ['tag_name' => 'v0.3.0', 'published_at' => '2026-12-16T12:00:00Z', 'html_url' => '', 'draft' => true],
        ]),
        DispatchWorkflow::class => MockResponse::make(['workflow_run_id' => 77, 'html_url' => 'https://github.com/example/suitecrm-client-acme/actions/runs/77']),
        ...$responses,
    ]);

    // The pages find the client in its snapshot, as the scheduler records it.
    app(RefreshClientSnapshots::class)->handle();

    return $gitHub;
}

/**
 * The inputs and ref of the one dispatch sent, and its workflow.
 *
 * @return array{workflow: string, ref: string, inputs: array<string, mixed>}
 */
function dispatched(MockClient $gitHub): array
{
    $gitHub->assertSentCount(1, DispatchWorkflow::class);

    $sent = null;
    $gitHub->assertSent(function (DispatchWorkflow $request) use (&$sent): bool {
        $body = $request->body()->all();
        preg_match('#/repos/[^/]+/suitecrm-client-acme/actions/workflows/([a-z.]+)/dispatches$#', $request->resolveEndpoint(), $matches);
        $sent = ['workflow' => $matches[1] ?? '', 'ref' => $body['ref'], 'inputs' => (array) $body['inputs']];

        return true;
    });

    return $sent;
}

describe('launching', function (): void {
    it('deploys a released version from its tag', function (): void {
        $gitHub = fakeClientGitHub();

        $this->actingAs($this->admin)
            ->post(route('clients.deploy.store', 'acme'), ['tag' => 'v0.1.0', 'environment' => 'production'])
            ->assertRedirect(route('clients.show', 'acme'));

        expect(dispatched($gitHub))->toBe([
            'workflow' => 'deploy.yml',
            'ref' => 'v0.1.0',
            'inputs' => ['environment' => 'production'],
        ]);

        $run = ClientRun::query()->sole();
        expect($run->action)->toBe(ClientAction::Deploy)
            ->and($run->environment)->toBe('production')
            ->and($run->run_id)->toBe(77)
            ->and($run->status)->toBe(ClientRunStatus::Queued)
            ->and($run->user_id)->toBe($this->admin->id);

        Queue::assertPushed(FollowClientRun::class, fn (FollowClientRun $job): bool => $job->runId === 77);
    });

    it('prepares the staging from main, with or without the copy, extensions with those they need', function (): void {
        $gitHub = fakeClientGitHub();

        $this->actingAs($this->admin)
            ->post(route('clients.staging.store', 'acme'), [
                'refresh' => false,
                'extensions' => ['pwa', 'french-company-validation'],
            ])
            ->assertRedirect(route('clients.show', 'acme'));

        expect(dispatched($gitHub))->toBe([
            'workflow' => 'staging.yml',
            'ref' => 'main',
            'inputs' => ['refresh' => false, 'extensions' => 'pwa french-company-fields french-company-validation'],
        ]);
        expect(ClientRun::query()->sole()->environment)->toBe('staging');
    });

    it('installs extensions from main, with those they need', function (): void {
        $gitHub = fakeClientGitHub();

        $this->actingAs($this->admin)
            ->post(route('clients.extensions.store', 'acme'), ['environment' => 'staging', 'extensions' => ['french-company-validation', 'custom-theme']])
            ->assertRedirect(route('clients.show', 'acme'));

        expect(dispatched($gitHub))->toBe([
            'workflow' => 'extensions.yml',
            'ref' => 'main',
            'inputs' => ['environment' => 'staging', 'extensions' => 'french-company-fields french-company-validation custom-theme'],
        ]);
    });

    it('offers the catalogue in both forms', function (string $form): void {
        fakeClientGitHub();

        $this->actingAs($this->admin)->get(route($form, 'acme'))->assertInertia(fn (Assert $page) => $page
            ->has('extensions', 7)
            ->where('extensions', fn ($options): bool => ! collect($options)->pluck('value')->contains('upstream-fixes'))
            ->missing('knownExtensions'));
    })->with(['clients.staging.create', 'clients.extensions.create']);

    it('keeps nothing when GitHub refuses the launch', function (): void {
        fakeClientGitHub([DispatchWorkflow::class => MockResponse::make(['message' => 'Workflow does not have workflow_dispatch'], 422)]);

        $this->actingAs($this->admin)
            ->from(route('clients.staging.create', 'acme'))
            ->post(route('clients.staging.store', 'acme'), ['refresh' => true])
            ->assertRedirect(route('clients.staging.create', 'acme'))
            ->assertInertiaFlash('error', __('clients.flash.launch_failed', ['reason' => __('repositories.errors.github', ['status' => 422, 'message' => 'Workflow does not have workflow_dispatch'])]));

        expect(ClientRun::query()->count())->toBe(0);
        Queue::assertNothingPushed();
    });
});

describe('refusals', function (): void {
    it('needs the permission of each action', function (): void {
        $gitHub = fakeClientGitHub();
        $viewer = User::factory()->withPermissions(PermissionName::ViewClients)->create();

        $this->actingAs($viewer)->get(route('clients.deploy.create', 'acme'))->assertForbidden();
        $this->actingAs($viewer)->post(route('clients.deploy.store', 'acme'), ['tag' => 'v0.2.0', 'environment' => 'staging'])->assertForbidden();
        $this->actingAs($viewer)->post(route('clients.staging.store', 'acme'), ['refresh' => false])->assertForbidden();
        $this->actingAs($viewer)->post(route('clients.extensions.store', 'acme'), ['environment' => 'staging', 'extensions' => ['pwa']])->assertForbidden();

        $this->actingAs($viewer)->get(route('clients.show', 'acme'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('can', ['deploy' => false, 'staging' => false, 'extensions' => false, 'mail' => false, 'standby' => false, 'move' => false, 'local_install' => false, 'retire' => false, 'scan' => false]));

        $gitHub->assertNotSent(DispatchWorkflow::class);
    });

    it('refuses a second action on the same client and environment', function (): void {
        $gitHub = fakeClientGitHub();
        ClientRun::factory()->create(['environment' => 'staging', 'status' => ClientRunStatus::Waiting]);

        $this->actingAs($this->admin)
            ->post(route('clients.deploy.store', 'acme'), ['tag' => 'v0.2.0', 'environment' => 'staging'])
            ->assertSessionHasErrors(['environment' => __('clients.errors.busy')]);
        $this->actingAs($this->admin)
            ->post(route('clients.staging.store', 'acme'), ['refresh' => false])
            ->assertSessionHasErrors('environment');

        $gitHub->assertNotSent(DispatchWorkflow::class);

        // The production is another environment: allowed.
        $this->actingAs($this->admin)
            ->post(route('clients.deploy.store', 'acme'), ['tag' => 'v0.2.0', 'environment' => 'production'])
            ->assertSessionHasNoErrors();
        $gitHub->assertSentCount(1, DispatchWorkflow::class);
    });

    it('deploys only a published version', function (string $tag): void {
        $gitHub = fakeClientGitHub();

        $this->actingAs($this->admin)
            ->post(route('clients.deploy.store', 'acme'), ['tag' => $tag, 'environment' => 'staging'])
            ->assertSessionHasErrors('tag');

        $gitHub->assertNotSent(DispatchWorkflow::class);
    })->with(['unknown' => 'v9.9.9', 'draft' => 'v0.3.0', 'branch' => 'main']);

    it('accepts only extensions of the catalogue, in both forms', function (string $route, array $fields, string $error): void {
        $gitHub = fakeClientGitHub();
        Extension::factory()->inactive()->create(['slug' => 'old-thing', 'name' => 'Old thing']);

        $this->actingAs($this->admin)
            ->post(route($route, 'acme'), ['environment' => 'staging', 'refresh' => false, ...$fields])
            ->assertSessionHasErrors([$error]);

        $gitHub->assertNotSent(DispatchWorkflow::class);
    })->with([
        'installation' => 'clients.extensions.store',
        'staging' => 'clients.staging.store',
    ])->with([
        'unknown' => [['extensions' => ['nope']], 'extensions.0'],
        'deactivated' => [['extensions' => ['old-thing']], 'extensions.0'],
        'of the core' => [['extensions' => ['upstream-fixes']], 'extensions.0'],
        'not a name' => [['extensions' => ['../pwa']], 'extensions.0'],
        // Typed names are no longer taken, even with a ticked one.
        'typed' => [['extensions' => ['pwa'], 'other_extensions' => 'login-background'], 'other_extensions'],
    ]);

    it('needs one extension to install', function (): void {
        $gitHub = fakeClientGitHub();

        $this->actingAs($this->admin)
            ->post(route('clients.extensions.store', 'acme'), ['environment' => 'staging'])
            ->assertSessionHasErrors('extensions');
        $this->actingAs($this->admin)
            ->post(route('clients.extensions.store', 'acme'), ['environment' => 'staging', 'other_extensions' => 'pwa'])
            ->assertSessionHasErrors(['extensions', 'other_extensions']);

        $gitHub->assertNotSent(DispatchWorkflow::class);
    });

    it('answers 404 for a client it does not know', function (): void {
        fakeClientGitHub();

        $this->actingAs($this->admin)->get(route('clients.show', 'nobody'))->assertNotFound();
        $this->actingAs($this->admin)->post(route('clients.staging.store', 'nobody'), ['refresh' => false])->assertNotFound();
    });
});

describe('following', function (): void {
    it('shows when GitHub waits for an approval', function (): void {
        fakeClientGitHub([GetWorkflowRun::class => MockResponse::make([
            'id' => 77, 'name' => 'Deploy', 'status' => 'waiting', 'conclusion' => null,
            'html_url' => 'https://github.com/example/suitecrm-client-acme/actions/runs/77', 'created_at' => '2026-12-17T10:00:00Z',
        ])]);
        $run = ClientRun::factory()->create(['run_id' => 77, 'environment' => 'production', 'status' => ClientRunStatus::Queued]);

        app(RefreshClientRun::class)->handle($run);

        expect($run->refresh()->status)->toBe(ClientRunStatus::Waiting)
            ->and($run->finished_at)->toBeNull();
    });

    it('records the end and reads the client again', function (): void {
        fakeClientGitHub([GetWorkflowRun::class => MockResponse::make([
            'id' => 77, 'name' => 'Deploy', 'status' => 'completed', 'conclusion' => 'success',
            'html_url' => 'https://github.com/example/suitecrm-client-acme/actions/runs/77', 'created_at' => '2026-12-17T10:00:00Z',
        ])]);
        $run = ClientRun::factory()->create(['repository' => 'suitecrm-client-acme', 'run_id' => 77, 'status' => ClientRunStatus::InProgress]);
        ClientSnapshot::query()->where('repository', 'suitecrm-client-acme')->update(['latest_release' => 'v0.1.0', 'updated_at' => now()->subHour()]);

        app(RefreshClientRun::class)->handle($run);

        $snapshot = ClientSnapshot::query()->where('repository', 'suitecrm-client-acme')->sole();
        expect($run->refresh()->status)->toBe(ClientRunStatus::Success)
            ->and($run->finished_at)->not->toBeNull()
            ->and($snapshot->latest_release)->toBe('v0.2.0')
            ->and($snapshot->updated_at->isAfter(now()->subMinute()))->toBeTrue();
    });

    it('frees the client when the run cannot be followed', function (): void {
        $run = ClientRun::factory()->create(['run_id' => 77, 'status' => ClientRunStatus::Waiting]);

        (new FollowClientRun($run, 77))->failed(new RuntimeException('GitHub silent'));

        expect($run->refresh()->status)->toBe(ClientRunStatus::Lost);
    });
});

it('shows the client, its latest versions and runs', function (): void {
    fakeClientGitHub([ListRepositoryRuns::class => MockResponse::make(['workflow_runs' => [
        ['id' => 77, 'path' => '.github/workflows/deploy.yml', 'head_branch' => 'v0.2.0', 'event' => 'workflow_dispatch', 'status' => 'waiting', 'conclusion' => null, 'html_url' => 'https://github.com/example/suitecrm-client-acme/actions/runs/77', 'created_at' => '2026-12-17T10:00:00Z'],
        ['id' => 76, 'path' => '.github/workflows/ci.yml', 'head_branch' => 'main', 'event' => 'push', 'status' => 'completed', 'conclusion' => 'success', 'html_url' => 'https://github.com/example/suitecrm-client-acme/actions/runs/76', 'created_at' => '2026-12-17T09:00:00Z'],
        ['id' => 75, 'path' => '.github/workflows/staging.yml', 'head_branch' => 'main', 'event' => 'workflow_dispatch', 'status' => 'completed', 'conclusion' => 'failure', 'html_url' => 'https://github.com/example/suitecrm-client-acme/actions/runs/75', 'created_at' => '2026-12-16T09:00:00Z'],
    ]])]);
    ClientRun::factory()->for($this->admin, 'launcher')->create(['run_id' => 77, 'environment' => 'production', 'status' => ClientRunStatus::Waiting]);

    $this->actingAs($this->admin)->get(route('clients.show', 'acme'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Clients/Show')
            ->where('client.slug', 'acme')
            ->where('following', true)
            ->where('can', ['deploy' => true, 'staging' => true, 'extensions' => true, 'mail' => true, 'standby' => true, 'move' => true, 'local_install' => true, 'retire' => true, 'scan' => true])
            ->missing('runs')
            ->loadDeferredProps(fn (Assert $reload) => $reload
                ->has('releases.items', 2)
                ->where('releases.items.0.tag', 'v0.2.0')
                ->has('runs.items', 2)
                ->where('runs.items.0.action', 'deploy')
                ->where('runs.items.0.version', 'v0.2.0')
                ->where('runs.items.0.environment', 'production')
                ->where('runs.items.0.status', 'waiting')
                ->where('runs.items.0.in_progress', true)
                ->where('runs.items.0.launched_by', 'Alice Admin')
                ->where('runs.items.1.action', 'staging')
                ->where('runs.items.1.status', 'failure')
                ->where('runs.items.1.launched_by', null)));
});

it('names the client in the forms, not its slug', function (string $route): void {
    fakeClientGitHub();
    Client::factory()->create(['name' => 'Acmé & Fils', 'slug' => 'acme', 'repository' => 'suitecrm-client-acme', 'step' => ClientStep::Done]);

    $this->actingAs($this->admin)->get(route($route, 'acme'))
        ->assertInertia(fn (Assert $page) => $page->where('client.name', 'Acmé & Fils')->where('client.slug', 'acme'));
})->with(['clients.deploy.create', 'clients.staging.create', 'clients.extensions.create', 'clients.mail.edit', 'clients.standby.edit']);
