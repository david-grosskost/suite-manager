<?php

use App\Enums\DemoExtension;
use App\Enums\DemoFailure;
use App\Enums\DemoStatus;
use App\Http\Integrations\GitHub\Auth\GitHubCredentials;
use App\Http\Integrations\GitHub\Requests\DispatchWorkflow;
use App\Http\Integrations\GitHub\Requests\GetWorkflowRun;
use App\Http\Integrations\GitHub\Requests\ListRunJobs;
use App\Jobs\FollowDemo;
use App\Models\Demo;
use App\Models\User;
use Illuminate\Support\Facades\Queue;
use Inertia\Testing\AssertableInertia as Assert;
use Saloon\Http\Faking\MockClient;
use Saloon\Http\Faking\MockResponse;
use Tests\Fakes\FakeGitHubCredentials;

beforeEach(function (): void {
    Queue::fake();
    $this->app->instance(GitHubCredentials::class, new FakeGitHubCredentials);
    config(['services.github.owner' => 'example']);
    $this->creator = User::factory()->limitedToOwnDemos()->create();
    $this->demo = Demo::factory()->ready()->for($this->creator, 'creator')->create([
        'slug' => 'atelier-martin',
        'prospect_first_name' => 'Claire',
        'extensions' => [DemoExtension::FrenchCompanyFields, DemoExtension::Pwa],
        'logo_url' => 'https://suite-manager.example.com/storage/logos/a.png',
        'run_id' => 1,
        'stages' => [
            'deploy' => ['status' => 'done', 'started_at' => '2026-12-12T09:30:00Z', 'completed_at' => '2026-12-12T09:31:00Z'],
            'configure' => ['status' => 'done', 'started_at' => '2026-12-12T09:31:00Z', 'completed_at' => '2026-12-12T09:32:00Z'],
        ],
    ]);
});

afterEach(fn () => MockClient::destroyGlobal());

/**
 * GitHub accepting configure-demo.yml, or refusing it.
 */
function gitHubConfiguration(int $status = 200): MockClient
{
    return MockClient::global([
        DispatchWorkflow::class => MockResponse::make(['workflow_run_id' => 99, 'html_url' => 'https://github.com/example/suitecrm-core/actions/runs/99'], $status),
    ]);
}

/**
 * Read the run configuring the demo once, in the given state.
 *
 * @param  list<array<string, mixed>>  $jobs
 */
function followConfiguration(Demo $demo, string $status, ?string $conclusion, array $jobs = []): FollowDemo
{
    MockClient::destroyGlobal();
    MockClient::global([
        GetWorkflowRun::class => MockResponse::make([
            'id' => $demo->run_id, 'name' => 'Reconfigurer une démo', 'status' => $status, 'conclusion' => $conclusion,
            'html_url' => 'https://github.com/x', 'created_at' => '2026-12-16T09:30:00Z',
        ]),
        ListRunJobs::class => MockResponse::make(['total_count' => count($jobs), 'jobs' => $jobs]),
    ]);

    $job = (new FollowDemo($demo, (int) $demo->run_id))->withFakeQueueInteractions();
    app()->call([$job, 'handle']);

    return $job;
}

it('sends the demo inputs with the hash of a new password, shown once', function (): void {
    $gitHub = gitHubConfiguration();

    $this->actingAs($this->creator)->post(route('demos.prospect-password', $this->demo))
        ->assertRedirect(route('demos.show', $this->demo));

    expect($this->demo->refresh()->status)->toBe(DemoStatus::Configuring)
        ->and($this->demo->run_id)->toBe(99)
        ->and($this->demo->failure)->toBeNull();

    $password = null;
    $this->get(route('demos.show', $this->demo))->assertInertia(function (Assert $page) use (&$password): void {
        $password = $page->toArray()['flash']['prospect_password'] ?? null;
        $page->where('demo.status', 'configuring')
            ->where('demo.can.renew_prospect_password', false)
            ->where('demo.can.delete', false);
    });
    expect($password)->toBeString()->toHaveLength(16);

    $this->get(route('demos.show', $this->demo))->assertInertia(fn (Assert $page) => $page->missingFlash('prospect_password'));

    $gitHub->assertSent(function (DispatchWorkflow $request) use ($password): bool {
        expect($request->resolveEndpoint())->toEndWith('/configure-demo.yml/dispatches');

        $inputs = $request->body()->all()['inputs'];

        expect(array_keys($inputs))->toEqualCanonicalizing([
            'client', 'extensions', 'prospect_first_name', 'prospect_last_name', 'prospect_email',
            'prospect_password_hash', 'logo_url', 'server_host', 'server_host_key',
        ])
            ->and($inputs)->toMatchArray([
                'client' => 'atelier-martin',
                'extensions' => 'french-company-fields pwa',
                'prospect_first_name' => 'Claire',
                'prospect_last_name' => 'Martin',
                'prospect_email' => 'claire@example.com',
                'logo_url' => 'https://suite-manager.example.com/storage/logos/a.png',
                'server_host' => $this->demo->server->host,
                'server_host_key' => $this->demo->server->ssh_host_key,
            ])
            ->and(json_encode($inputs))->not->toContain($password)
            ->and(password_verify(md5($password), $inputs['prospect_password_hash']))->toBeTrue();

        return true;
    });

    Queue::assertPushed(FollowDemo::class, fn (FollowDemo $job): bool => $job->runId === 99);
});

it('changes nothing when GitHub refuses the request', function (): void {
    gitHubConfiguration(403);

    $this->actingAs($this->creator)->post(route('demos.prospect-password', $this->demo))
        ->assertRedirect(route('demos.show', $this->demo));

    expect($this->demo->refresh()->status)->toBe(DemoStatus::Ready)->and($this->demo->run_id)->toBe(1);
    Queue::assertNothingPushed();
    $this->get(route('demos.show', $this->demo))->assertInertia(fn (Assert $page) => $page
        ->hasFlash('error')
        ->missingFlash('prospect_password'));
});

it('is only for a ready demo, by the people who create demos and see it', function (): void {
    $gitHub = gitHubConfiguration();

    $this->post(route('demos.prospect-password', $this->demo))->assertRedirect(route('login'));
    $this->actingAs(User::factory()->limitedToOwnDemos()->create())
        ->post(route('demos.prospect-password', $this->demo))->assertForbidden();

    foreach ([DemoStatus::Creating, DemoStatus::Failed, DemoStatus::Configuring, DemoStatus::Deleting, DemoStatus::Missing] as $status) {
        $this->demo->update(['status' => $status]);
        $this->actingAs($this->creator)->post(route('demos.prospect-password', $this->demo))->assertForbidden();
    }

    $gitHub->assertNothingSent();
});

it('keeps the creation stages and is ready again once configured', function (): void {
    $this->demo->update(['status' => DemoStatus::Configuring, 'run_id' => 99]);

    followConfiguration($this->demo, 'in_progress', null, [
        ['id' => 1, 'name' => 'configure / configure', 'status' => 'in_progress', 'conclusion' => null, 'steps' => [], 'started_at' => '2026-12-16T09:30:05Z', 'completed_at' => null],
    ])->assertReleased(FollowDemo::INTERVAL);

    $this->actingAs($this->creator)->get(route('demos.show', $this->demo))->assertInertia(fn (Assert $page) => $page
        ->where('demo.status', 'configuring')
        ->where('demo.stages.0.status', 'done')
        ->where('demo.stages.1.status', 'running'));

    followConfiguration($this->demo, 'completed', 'success')->assertNotReleased();

    expect($this->demo->refresh()->status)->toBe(DemoStatus::Ready)
        ->and($this->demo->failure)->toBeNull()
        ->and($this->demo->stages['deploy']['status'])->toBe('done');
});

it('stays ready, with a warning, when the configuration fails', function (): void {
    $this->demo->update(['status' => DemoStatus::Configuring, 'run_id' => 99]);

    followConfiguration($this->demo, 'completed', 'failure')->assertNotReleased();

    expect($this->demo->refresh()->status)->toBe(DemoStatus::Ready)
        ->and($this->demo->failure)->toBe(DemoFailure::Configuration);

    $this->actingAs($this->creator)->get(route('demos.show', $this->demo))->assertInertia(fn (Assert $page) => $page
        ->where('demo.can.renew_prospect_password', true)
        ->where('demo.can.retry', false));
});

it('stays ready, with a warning, when the configuration cannot be followed', function (): void {
    $this->demo->update(['status' => DemoStatus::Configuring, 'run_id' => 99]);

    (new FollowDemo($this->demo, 99))->failed(new RuntimeException('GitHub is down'));

    expect($this->demo->refresh()->status)->toBe(DemoStatus::Ready)
        ->and($this->demo->failure)->toBe(DemoFailure::Configuration);
});
