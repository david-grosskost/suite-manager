<?php

use App\Enums\DemoFailure;
use App\Enums\DemoStatus;
use App\Enums\PermissionName;
use App\Http\Integrations\GitHub\Auth\GitHubCredentials;
use App\Http\Integrations\GitHub\Requests\DispatchWorkflow;
use App\Http\Integrations\GitHub\Requests\GetWorkflowRun;
use App\Http\Integrations\GitHub\Requests\ListRunJobs;
use App\Jobs\FollowDemo;
use App\Models\Client;
use App\Models\Demo;
use App\Models\Extension;
use App\Models\User;
use App\Notifications\DemoExtensionsAdded;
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

    Extension::query()->delete();
    Extension::factory()->create(['slug' => 'base-fields', 'name' => 'Base fields']);
    Extension::factory()->create(['slug' => 'invoices', 'name' => 'Invoices', 'requires' => ['base-fields', 'core-theme']]);
    Extension::factory()->create(['slug' => 'pwa', 'name' => 'PWA']);
    Extension::factory()->create(['slug' => 'agenda', 'name' => 'Agenda']);
    Extension::factory()->inactive()->create(['slug' => 'old-thing', 'name' => 'Old thing']);
    Extension::factory()->create(['slug' => 'core-theme', 'name' => 'Core theme', 'provided_by_core' => true]);

    $this->creator = User::factory()->withPermissions(PermissionName::ViewOwnDemos, PermissionName::AddDemoExtensions)->create();
    $this->demo = Demo::factory()->ready()->for($this->creator, 'creator')->withExtensions(['pwa'])->create([
        'slug' => 'atelier-martin',
        'logo_url' => 'https://suite-manager.example.com/storage/logos/a.png',
        'run_id' => 1,
    ]);
});

afterEach(fn () => MockClient::destroyGlobal());

/**
 * GitHub accepting add-demo-extensions.yml, or refusing it.
 */
function gitHubExtensions(int $status = 200, int $runId = 99): MockClient
{
    MockClient::destroyGlobal();

    return MockClient::global([
        DispatchWorkflow::class => MockResponse::make(['workflow_run_id' => $runId, 'html_url' => "https://github.com/example/suitecrm-core/actions/runs/{$runId}"], $status),
    ]);
}

/**
 * Read the run adding extensions once, in the given state.
 */
function followExtensions(Demo $demo, string $status, ?string $conclusion): FollowDemo
{
    MockClient::destroyGlobal();
    MockClient::global([
        GetWorkflowRun::class => MockResponse::make([
            'id' => $demo->run_id, 'name' => 'Ajouter des extensions à une démo', 'status' => $status, 'conclusion' => $conclusion,
            'html_url' => 'https://github.com/x', 'created_at' => '2026-12-23T09:30:00Z',
        ]),
        ListRunJobs::class => MockResponse::make(['total_count' => 1, 'jobs' => [
            ['id' => 1, 'name' => 'extensions / extensions', 'status' => $status, 'conclusion' => $conclusion, 'steps' => [], 'started_at' => '2026-12-23T09:30:05Z', 'completed_at' => null],
        ]]),
    ]);

    $job = (new FollowDemo($demo, (int) $demo->run_id))->withFakeQueueInteractions();
    app()->call([$job, 'handle']);

    return $job;
}

/**
 * @return list<string>
 */
function installedSlugs(Demo $demo): array
{
    return array_values($demo->refresh()->extensions->pluck('slug')->all());
}

it('offers the active extensions, those it has shown as installed', function (): void {
    $this->actingAs($this->creator)->get(route('demos.show', $this->demo))->assertInertia(fn (Assert $page) => $page
        ->where('demo.can.add_extensions', true)
        ->where('demo.can.retry_extensions', false)
        ->where('demo.pending_extensions', [])
        ->where('demo.extension_slugs', ['pwa'])
        // Not old-thing (inactive), not core-theme (in the core).
        ->where('extensionOptions', fn ($options): bool => collect($options)->pluck('value')->all() === ['agenda', 'base-fields', 'invoices', 'pwa'])
        ->where('extensionOptions.2.requires', ['base-fields', 'core-theme']));
});

it('sends the extensions and their requirements, and nothing else', function (): void {
    $gitHub = gitHubExtensions();

    $this->actingAs($this->creator)
        ->post(route('demos.extensions.store', $this->demo), ['extensions' => ['invoices', 'pwa']])
        ->assertSessionHasErrors('extensions.1');
    $gitHub->assertNothingSent();

    $this->actingAs($this->creator)
        ->post(route('demos.extensions.store', $this->demo), ['extensions' => ['invoices']])
        ->assertRedirect(route('demos.show', $this->demo))
        ->assertSessionHasNoErrors();

    $gitHub->assertSent(function (DispatchWorkflow $request): bool {
        expect($request->resolveEndpoint())->toEndWith('/add-demo-extensions.yml/dispatches');
        $inputs = $request->body()->all()['inputs'];

        // No password, no logo, no prospect: they cannot change.
        expect($inputs)->toBe([
            'client' => 'atelier-martin',
            // What it needs first; the core's are already there.
            'extensions' => 'base-fields invoices',
            'server_host' => $this->demo->server->host,
            'server_host_key' => $this->demo->server->ssh_host_key,
        ]);

        return true;
    });

    $this->demo->refresh();
    expect($this->demo->status)->toBe(DemoStatus::AddingExtensions)
        ->and($this->demo->pending_extensions)->toBe(['base-fields', 'invoices'])
        ->and($this->demo->extensions_requested_by)->toBe($this->creator->id)
        ->and($this->demo->run_id)->toBe(99)
        // Not yet: only once the run succeeded.
        ->and(installedSlugs($this->demo))->toBe(['pwa']);
    Queue::assertPushed(FollowDemo::class, fn (FollowDemo $job): bool => $job->runId === 99);

    $this->get(route('demos.show', $this->demo))->assertInertia(fn (Assert $page) => $page
        ->where('demo.status', 'adding_extensions')
        ->where('demo.pending_extensions', ['Base fields', 'Invoices'])
        ->where('demo.can.add_extensions', false)
        ->where('demo.can.renew_prospect_password', false)
        ->where('demo.can.delete', false)
        ->where('extensionOptions', []));
});

it('keeps the extensions in the demo list once the run succeeded, and tells who asked', function (): void {
    gitHubExtensions();
    $salesperson = User::factory()->withPermissions(PermissionName::ViewAllDemos, PermissionName::AddDemoExtensions)->create();
    $this->actingAs($salesperson)->post(route('demos.extensions.store', $this->demo), ['extensions' => ['invoices', 'agenda']]);

    followExtensions($this->demo->refresh(), 'in_progress', null)->assertReleased(FollowDemo::INTERVAL);
    expect($this->demo->refresh()->status)->toBe(DemoStatus::AddingExtensions);
    Notification::assertNothingSent();

    followExtensions($this->demo, 'completed', 'success')->assertNotReleased();

    $this->demo->refresh();
    expect($this->demo->status)->toBe(DemoStatus::Ready)
        ->and($this->demo->failure)->toBeNull()
        ->and($this->demo->pending_extensions)->toBeNull()
        ->and(installedSlugs($this->demo))->toBe(['pwa', 'base-fields', 'invoices', 'agenda'])
        // « Passer en prod » takes them with the others.
        ->and($this->demo->extensionList())->toBe('pwa base-fields invoices agenda');

    Notification::assertSentTo($salesperson, DemoExtensionsAdded::class, fn (DemoExtensionsAdded $notification): bool => $notification->succeeded);
    Notification::assertNotSentTo($this->creator, DemoExtensionsAdded::class);
});

it('adds nothing when the run fails, and « Relancer » sends the same extensions', function (): void {
    gitHubExtensions();
    $this->actingAs($this->creator)->post(route('demos.extensions.store', $this->demo), ['extensions' => ['invoices']]);

    followExtensions($this->demo->refresh(), 'completed', 'failure')->assertNotReleased();

    $this->demo->refresh();
    expect($this->demo->status)->toBe(DemoStatus::Ready)
        ->and($this->demo->failure)->toBe(DemoFailure::Extensions)
        ->and($this->demo->pending_extensions)->toBe(['base-fields', 'invoices'])
        ->and(installedSlugs($this->demo))->toBe(['pwa']);
    Notification::assertSentTo($this->creator, DemoExtensionsAdded::class, fn (DemoExtensionsAdded $notification): bool => ! $notification->succeeded);

    $this->get(route('demos.show', $this->demo))->assertInertia(fn (Assert $page) => $page
        ->where('demo.status', 'ready')
        ->where('demo.failure', 'extensions')
        ->where('demo.pending_extensions', ['Base fields', 'Invoices'])
        ->where('demo.can.retry_extensions', true)
        ->where('demo.can.retry', false));

    $gitHub = gitHubExtensions(runId: 100);
    $this->post(route('demos.extensions.retry', $this->demo))->assertRedirect(route('demos.show', $this->demo));

    $gitHub->assertSent(fn (DispatchWorkflow $request): bool => $request->body()->all()['inputs']['extensions'] === 'base-fields invoices');
    expect($this->demo->refresh()->status)->toBe(DemoStatus::AddingExtensions)
        ->and($this->demo->failure)->toBeNull()
        ->and($this->demo->run_id)->toBe(100);

    followExtensions($this->demo, 'completed', 'success');
    expect(installedSlugs($this->demo))->toBe(['pwa', 'base-fields', 'invoices']);
});

it('adds nothing when the run cannot be followed', function (): void {
    $this->demo->update(['status' => DemoStatus::AddingExtensions, 'run_id' => 99, 'pending_extensions' => ['agenda'], 'extensions_requested_by' => $this->creator->id]);

    (new FollowDemo($this->demo, 99))->failed(new RuntimeException('GitHub is down'));

    expect($this->demo->refresh()->status)->toBe(DemoStatus::Ready)
        ->and($this->demo->failure)->toBe(DemoFailure::Extensions)
        ->and($this->demo->pending_extensions)->toBe(['agenda'])
        ->and(installedSlugs($this->demo))->toBe(['pwa']);
    Notification::assertSentTo($this->creator, DemoExtensionsAdded::class);
});

it('changes nothing when GitHub refuses the request', function (): void {
    gitHubExtensions(403);

    $this->actingAs($this->creator)->post(route('demos.extensions.store', $this->demo), ['extensions' => ['agenda']])
        ->assertRedirect(route('demos.show', $this->demo));

    expect($this->demo->refresh()->status)->toBe(DemoStatus::Ready)
        ->and($this->demo->run_id)->toBe(1)
        ->and($this->demo->pending_extensions)->toBeNull();
    Queue::assertNothingPushed();
    $this->get(route('demos.show', $this->demo))->assertInertia(fn (Assert $page) => $page->hasFlash('error'));
});

describe('refusals', function (): void {
    it('needs the permission demos.extensions', function (): void {
        $gitHub = gitHubExtensions();
        $viewer = User::factory()->withPermissions(PermissionName::ViewAllDemos, PermissionName::CreateDemos)->create();

        $this->actingAs($viewer)->get(route('demos.show', $this->demo))->assertInertia(fn (Assert $page) => $page
            ->where('demo.can.add_extensions', false)
            ->where('extensionOptions', []));
        $this->actingAs($viewer)->post(route('demos.extensions.store', $this->demo), ['extensions' => ['agenda']])->assertForbidden();
        $this->post(route('demos.extensions.retry', $this->demo))->assertForbidden();

        // Someone else's demo, without demos.view-all.
        $other = User::factory()->withPermissions(PermissionName::ViewOwnDemos, PermissionName::AddDemoExtensions)->create();
        $this->actingAs($other)->post(route('demos.extensions.store', $this->demo), ['extensions' => ['agenda']])->assertForbidden();

        $gitHub->assertNothingSent();
    });

    it('is only for a ready demo, one run at a time, before « Passer en prod »', function (): void {
        $gitHub = gitHubExtensions();

        foreach ([DemoStatus::Creating, DemoStatus::Failed, DemoStatus::Configuring, DemoStatus::AddingExtensions, DemoStatus::Deleting, DemoStatus::Missing] as $status) {
            $this->demo->update(['status' => $status]);
            $this->actingAs($this->creator)->post(route('demos.extensions.store', $this->demo), ['extensions' => ['agenda']])->assertForbidden();
        }

        $this->demo->update(['status' => DemoStatus::Ready]);
        $client = Client::factory()->create(['demo_id' => $this->demo->id]);
        $this->actingAs($this->creator)->post(route('demos.extensions.store', $this->demo), ['extensions' => ['agenda']])->assertForbidden();

        $client->delete();
        $this->demo->update(['promoted_at' => now()]);
        $this->actingAs($this->creator)->post(route('demos.extensions.store', $this->demo), ['extensions' => ['agenda']])->assertForbidden();

        $gitHub->assertNothingSent();
    });

    it('refuses no extension, one it has, an inactive one or one of the core', function (): void {
        $gitHub = gitHubExtensions();

        $this->actingAs($this->creator)
            ->post(route('demos.extensions.store', $this->demo), ['extensions' => []])
            ->assertSessionHasErrors(['extensions' => __('demos.extensions.errors.none')]);

        foreach ([
            'pwa' => __('extensions.validation.installed', ['name' => 'PWA']),
            'old-thing' => __('extensions.validation.inactive', ['name' => 'Old thing']),
            'core-theme' => __('extensions.validation.core', ['name' => 'Core theme']),
            'unknown' => __('extensions.validation.unknown', ['name' => 'unknown']),
        ] as $slug => $message) {
            $this->actingAs($this->creator)
                ->post(route('demos.extensions.store', $this->demo), ['extensions' => [$slug]])
                ->assertSessionHasErrors(['extensions.0' => $message]);
        }

        $this->post(route('demos.extensions.retry', $this->demo))->assertForbidden();

        $gitHub->assertNothingSent();
        expect($this->demo->refresh()->status)->toBe(DemoStatus::Ready);
    });
});
