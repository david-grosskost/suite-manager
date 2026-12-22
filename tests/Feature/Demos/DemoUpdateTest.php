<?php

use App\Actions\Demos\LatestCoreVersion;
use App\Enums\DemoFailure;
use App\Enums\DemoStatus;
use App\Enums\PermissionName;
use App\Enums\RoleName;
use App\Http\Integrations\GitHub\Auth\GitHubCredentials;
use App\Http\Integrations\GitHub\Requests\DispatchWorkflow;
use App\Http\Integrations\GitHub\Requests\GetLatestRelease;
use App\Http\Integrations\GitHub\Requests\GetWorkflowRun;
use App\Http\Integrations\GitHub\Requests\ListReleases;
use App\Http\Integrations\GitHub\Requests\ListRunJobs;
use App\Jobs\FollowDemo;
use App\Models\Client;
use App\Models\Demo;
use App\Models\User;
use App\Notifications\DemoUpdated;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Inertia\Testing\AssertableInertia as Assert;
use Saloon\Http\Faking\MockClient;
use Saloon\Http\Faking\MockResponse;
use Tests\Fakes\FakeGitHubCredentials;

beforeEach(function (): void {
    Queue::fake();
    Notification::fake();
    $this->app->instance(GitHubCredentials::class, new FakeGitHubCredentials);
    config(['services.github.owner' => 'example']);

    $this->creator = User::factory()->withPermissions(PermissionName::ViewOwnDemos, PermissionName::UpdateDemos)->create();
    $this->demo = Demo::factory()->ready()->for($this->creator, 'creator')->create([
        'slug' => 'atelier-martin',
        'core_version' => '0.34.1',
        'run_id' => 1,
    ]);
    latestCoreRelease('v0.35.0');
});

afterEach(fn () => MockClient::destroyGlobal());

/**
 * The scheduler has read this latest release of the core.
 */
function latestCoreRelease(string $tag): void
{
    MockClient::destroyGlobal();
    MockClient::global([
        GetLatestRelease::class => MockResponse::make(['tag_name' => $tag, 'published_at' => '2026-12-24T08:00:00Z', 'html_url' => 'https://github.com/x']),
    ]);
    app(LatestCoreVersion::class)->refresh();
    MockClient::destroyGlobal();
}

/**
 * GitHub accepting update-demo.yml, or refusing it.
 */
function gitHubUpdate(int $status = 200): MockClient
{
    MockClient::destroyGlobal();

    return MockClient::global([
        DispatchWorkflow::class => MockResponse::make(['workflow_run_id' => 99, 'html_url' => 'https://github.com/example/suitecrm-core/actions/runs/99'], $status),
    ]);
}

/**
 * Read the run updating the demo once, in the given state.
 */
function followUpdate(Demo $demo, string $status, ?string $conclusion): FollowDemo
{
    MockClient::destroyGlobal();
    MockClient::global([
        GetWorkflowRun::class => MockResponse::make([
            'id' => $demo->run_id, 'name' => 'Mettre à jour une démo', 'status' => $status, 'conclusion' => $conclusion,
            'html_url' => 'https://github.com/x', 'created_at' => '2026-12-25T09:30:00Z',
        ]),
        ListRunJobs::class => MockResponse::make(['total_count' => 1, 'jobs' => [
            ['id' => 1, 'name' => 'update / deploy / deploy', 'status' => $status, 'conclusion' => $conclusion, 'steps' => [], 'started_at' => '2026-12-25T09:30:05Z', 'completed_at' => null],
        ]]),
    ]);

    $job = (new FollowDemo($demo, (int) $demo->run_id))->withFakeQueueInteractions();
    app()->call([$job, 'handle']);

    return $job;
}

it('offers the latest version of the core when it is newer than the demo\'s', function (string $running, ?string $offered): void {
    $this->demo->update(['core_version' => $running]);

    $this->actingAs($this->creator)->get(route('demos.show', $this->demo))->assertInertia(fn (Assert $page) => $page
        ->where('demo.core_version', $running)
        ->where('demo.available_version', $offered)
        ->where('demo.can.update', true));
    // The same mark in the list.
    $this->get(route('demos.data', ['draw' => 1, 'start' => 0, 'length' => 10]))
        ->assertJsonPath('data.0.core_version', $running)
        ->assertJsonPath('data.0.available_version', $offered);
})->with([
    'older' => ['0.34.1', '0.35.0'],
    'older, compared as a version' => ['0.9.0', '0.35.0'],
    'the same' => ['0.35.0', null],
    'newer' => ['0.36.0', null],
]);

it('sends the version shown, and nothing that could rewrite the demo', function (): void {
    $gitHub = gitHubUpdate();

    $this->actingAs($this->creator)->post(route('demos.update', $this->demo))->assertRedirect(route('demos.show', $this->demo));

    $gitHub->assertSent(function (DispatchWorkflow $request): bool {
        expect($request->resolveEndpoint())->toEndWith('/update-demo.yml/dispatches')
            // No prospect, no logo, no extension: they cannot change.
            ->and($request->body()->all()['inputs'])->toBe([
                'client' => 'atelier-martin',
                'version' => '0.35.0',
                'server_host' => $this->demo->server->host,
                'server_host_key' => $this->demo->server->ssh_host_key,
            ]);

        return true;
    });

    $this->demo->refresh();
    expect($this->demo->status)->toBe(DemoStatus::Updating)
        ->and($this->demo->pending_version)->toBe('0.35.0')
        ->and($this->demo->update_requested_by)->toBe($this->creator->id)
        // Not yet: only once the run succeeded.
        ->and($this->demo->core_version)->toBe('0.34.1')
        ->and($this->demo->run_id)->toBe(99);
    Queue::assertPushed(FollowDemo::class, fn (FollowDemo $job): bool => $job->runId === 99);

    $this->get(route('demos.show', $this->demo))->assertInertia(fn (Assert $page) => $page
        ->where('demo.status', 'updating')
        ->where('demo.can.update', false)
        ->where('demo.can.add_extensions', false)
        ->where('demo.can.promote', false)
        ->where('demo.can.delete', false));
});

it('records the new version once the run succeeded, and tells who asked', function (): void {
    gitHubUpdate();
    $salesperson = User::factory()->withPermissions(PermissionName::ViewAllDemos, PermissionName::UpdateDemos)->create();
    $this->actingAs($salesperson)->post(route('demos.update', $this->demo));

    followUpdate($this->demo->refresh(), 'in_progress', null)->assertReleased(FollowDemo::INTERVAL);
    expect($this->demo->refresh()->status)->toBe(DemoStatus::Updating);
    Notification::assertNothingSent();

    followUpdate($this->demo, 'completed', 'success')->assertNotReleased();

    expect($this->demo->refresh()->status)->toBe(DemoStatus::Ready)
        ->and($this->demo->failure)->toBeNull()
        ->and($this->demo->core_version)->toBe('0.35.0')
        ->and($this->demo->pending_version)->toBeNull();
    Notification::assertSentTo($salesperson, DemoUpdated::class, function (DemoUpdated $notification) use ($salesperson): bool {
        expect($notification->toWebPush($salesperson)->toArray()['body'])->toContain('0.35.0');

        return $notification->succeeded;
    });
    Notification::assertNotSentTo($this->creator, DemoUpdated::class);
});

it('keeps the former version when the run fails, and can be launched again', function (): void {
    gitHubUpdate();
    $this->actingAs($this->creator)->post(route('demos.update', $this->demo));

    followUpdate($this->demo->refresh(), 'completed', 'failure')->assertNotReleased();

    expect($this->demo->refresh()->status)->toBe(DemoStatus::Ready)
        ->and($this->demo->failure)->toBe(DemoFailure::Update)
        ->and($this->demo->core_version)->toBe('0.34.1');
    Notification::assertSentTo($this->creator, DemoUpdated::class, fn (DemoUpdated $notification): bool => ! $notification->succeeded);

    $this->get(route('demos.show', $this->demo))->assertInertia(fn (Assert $page) => $page
        ->where('demo.failure', 'update')
        ->where('demo.available_version', '0.35.0')
        ->where('demo.can.update', true));

    gitHubUpdate();
    $this->post(route('demos.update', $this->demo));
    expect($this->demo->refresh()->status)->toBe(DemoStatus::Updating)
        ->and($this->demo->failure)->toBeNull();
});

it('keeps the former version when the run cannot be followed', function (): void {
    $this->demo->update(['status' => DemoStatus::Updating, 'run_id' => 99, 'pending_version' => '0.35.0', 'update_requested_by' => $this->creator->id]);

    (new FollowDemo($this->demo, 99))->failed(new RuntimeException('GitHub is down'));

    expect($this->demo->refresh()->status)->toBe(DemoStatus::Ready)
        ->and($this->demo->failure)->toBe(DemoFailure::Update)
        ->and($this->demo->core_version)->toBe('0.34.1');
    Notification::assertSentTo($this->creator, DemoUpdated::class);
});

it('changes nothing when GitHub refuses the request', function (): void {
    gitHubUpdate(403);

    $this->actingAs($this->creator)->post(route('demos.update', $this->demo));

    expect($this->demo->refresh()->status)->toBe(DemoStatus::Ready)
        ->and($this->demo->pending_version)->toBeNull();
    Queue::assertNothingPushed();
    $this->get(route('demos.show', $this->demo))->assertInertia(fn (Assert $page) => $page->hasFlash('error'));
});

describe('refusals', function (): void {
    it('needs the permission demos.update, given with demos.extensions', function (): void {
        $gitHub = gitHubUpdate();

        $viewer = User::factory()->withPermissions(PermissionName::ViewAllDemos, PermissionName::AddDemoExtensions)->create();
        $this->actingAs($viewer)->post(route('demos.update', $this->demo))->assertForbidden();

        // Someone else's demo, without demos.view-all.
        $other = User::factory()->withPermissions(PermissionName::ViewOwnDemos, PermissionName::UpdateDemos)->create();
        $this->actingAs($other)->post(route('demos.update', $this->demo))->assertForbidden();

        $gitHub->assertNothingSent();

        foreach (RoleName::cases() as $role) {
            expect(in_array(PermissionName::UpdateDemos, $role->permissions(), true))
                ->toBe(in_array(PermissionName::AddDemoExtensions, $role->permissions(), true));
        }
    });

    it('is only for a ready demo, one run at a time, before « Passer en prod »', function (): void {
        $gitHub = gitHubUpdate();
        $this->actingAs($this->creator);

        foreach (array_filter(DemoStatus::cases(), fn (DemoStatus $status): bool => $status !== DemoStatus::Ready) as $status) {
            $this->demo->update(['status' => $status]);
            $this->post(route('demos.update', $this->demo))->assertForbidden();
        }

        $this->demo->update(['status' => DemoStatus::Ready]);
        $client = Client::factory()->create(['demo_id' => $this->demo->id]);
        $this->post(route('demos.update', $this->demo))->assertForbidden();

        $client->delete();
        $this->demo->update(['promoted_at' => now()]);
        $this->post(route('demos.update', $this->demo))->assertForbidden();

        $gitHub->assertNothingSent();
    });

    it('sends nothing when no newer version is known', function (?string $running): void {
        $gitHub = gitHubUpdate();
        $this->demo->update(['core_version' => $running]);

        $this->actingAs($this->creator)->post(route('demos.update', $this->demo));

        $gitHub->assertNothingSent();
        expect($this->demo->refresh()->status)->toBe(DemoStatus::Ready);
    })->with(['up to date' => '0.35.0', 'unknown' => null]);
});

describe('demos:read-versions', function (): void {
    it('gives each demo the release in force when it was created', function (): void {
        $this->demo->update(['core_version' => null, 'launched_at' => '2026-12-17 07:33:00']);
        $older = Demo::factory()->ready()->create(['core_version' => null, 'launched_at' => '2026-12-16 09:00:00']);
        $failed = Demo::factory()->failed()->create(['core_version' => null, 'launched_at' => '2026-12-17 07:33:00']);
        $known = Demo::factory()->ready()->create(['core_version' => '0.20.0', 'launched_at' => '2026-12-17 07:33:00']);

        MockClient::global([
            GetLatestRelease::class => MockResponse::make(['tag_name' => 'v0.36.0', 'published_at' => '2026-12-24T08:00:00Z']),
            ListReleases::class => MockResponse::make([
                ['tag_name' => 'v0.36.0', 'published_at' => '2026-12-24T08:00:00Z'],
                ['tag_name' => 'v0.34.1', 'published_at' => '2026-12-16T12:29:03Z'],
                ['tag_name' => 'v0.34.0', 'published_at' => '2026-12-16T08:34:28Z'],
            ]),
        ]);

        $this->artisan('demos:read-versions')->assertSuccessful();

        expect(app(LatestCoreVersion::class)->handle())->toBe('0.36.0')
            ->and($this->demo->refresh()->core_version)->toBe('0.34.1')
            ->and($older->refresh()->core_version)->toBe('0.34.0')
            ->and($failed->refresh()->core_version)->toBeNull()
            ->and($known->refresh()->core_version)->toBe('0.20.0');
    });

    it('keeps the version known when GitHub does not answer', function (): void {
        MockClient::global([GetLatestRelease::class => MockResponse::make([], 500)]);

        $this->artisan('demos:read-versions')->assertFailed();

        expect(app(LatestCoreVersion::class)->handle())->toBe('0.35.0');
    });
});
