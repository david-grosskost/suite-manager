<?php

use App\Enums\DemoFailure;
use App\Enums\DemoStatus;
use App\Enums\PermissionName;
use App\Http\Integrations\GitHub\Auth\GitHubCredentials;
use App\Http\Integrations\GitHub\Requests\DispatchWorkflow;
use App\Http\Integrations\GitHub\Requests\GetWorkflowRun;
use App\Http\Integrations\GitHub\Requests\ListRunJobs;
use App\Jobs\FollowDemo;
use App\Models\Demo;
use App\Models\User;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Saloon\Http\Faking\MockClient;
use Saloon\Http\Faking\MockResponse;
use Tests\Fakes\FakeGitHubCredentials;

beforeEach(function (): void {
    Queue::fake();
    $this->app->instance(GitHubCredentials::class, new FakeGitHubCredentials);
    config(['services.github.owner' => 'example']);
    $this->creator = User::factory()->limitedToOwnDemos()->create();
    $this->demo = Demo::factory()->ready()->for($this->creator, 'creator')->create(['slug' => 'atelier-martin', 'run_id' => 1]);
});

afterEach(fn () => MockClient::destroyGlobal());

/**
 * GitHub accepting the deletion, or refusing it.
 */
function gitHubDeletion(int $status = 200): MockClient
{
    return MockClient::global([
        DispatchWorkflow::class => MockResponse::make(['workflow_run_id' => 88, 'html_url' => 'https://github.com/x'], $status),
    ]);
}

/**
 * Read the run deleting the demo once, in the given state.
 */
function followDeletion(Demo $demo, string $status, ?string $conclusion): FollowDemo
{
    MockClient::destroyGlobal();
    MockClient::global([
        GetWorkflowRun::class => MockResponse::make([
            'id' => $demo->run_id, 'name' => 'Supprimer une démo', 'status' => $status, 'conclusion' => $conclusion,
            'html_url' => 'https://github.com/x', 'created_at' => '2026-12-12T09:30:00Z',
        ]),
        ListRunJobs::class => MockResponse::make(['total_count' => 0, 'jobs' => []]),
    ]);

    $job = (new FollowDemo($demo, (int) $demo->run_id))->withFakeQueueInteractions();
    app()->call([$job, 'handle']);

    return $job;
}

it('launches the deletion with nothing to type', function (): void {
    $gitHub = gitHubDeletion();

    $this->actingAs($this->creator)->delete(route('demos.destroy', $this->demo))
        ->assertRedirect(route('demos.index'));

    expect($this->demo->refresh()->status)->toBe(DemoStatus::Deleting)->and($this->demo->run_id)->toBe(88);

    $gitHub->assertSent(fn (DispatchWorkflow $request): bool => str_ends_with($request->resolveEndpoint(), '/delete-demo.yml/dispatches')
        && $request->body()->all()['inputs'] === [
            'client' => 'atelier-martin',
            'confirm' => 'demo-atelier-martin',
            'server_host' => $this->demo->server->host,
            'server_host_key' => $this->demo->server->ssh_host_key,
        ]);
    Queue::assertPushed(FollowDemo::class, fn (FollowDemo $job): bool => $job->runId === 88);
});

it('changes nothing when GitHub refuses the request', function (): void {
    gitHubDeletion(403);

    $this->actingAs($this->creator)->delete(route('demos.destroy', $this->demo))->assertRedirect(route('demos.index'));

    expect($this->demo->refresh()->status)->toBe(DemoStatus::Ready);
    Queue::assertNothingPushed();
    $this->get(route('demos.index'))->assertInertia(fn (Assert $page) => $page->hasFlash('error'));
});

it('is refused on the demo of someone else and while a run is at work', function (): void {
    $gitHub = gitHubDeletion();

    $this->actingAs(User::factory()->limitedToOwnDemos()->create())->delete(route('demos.destroy', $this->demo))->assertForbidden();

    foreach ([DemoStatus::Creating, DemoStatus::Deleting] as $status) {
        $this->demo->update(['status' => $status]);
        $this->actingAs($this->creator)->delete(route('demos.destroy', $this->demo))->assertForbidden();
    }

    $gitHub->assertNothingSent();
});

it('is open to the people who see every demo', function (): void {
    gitHubDeletion();

    $this->actingAs(User::factory()->administrator()->create())->delete(route('demos.destroy', $this->demo))
        ->assertRedirect(route('demos.index'));

    expect($this->demo->refresh()->status)->toBe(DemoStatus::Deleting);
});

it('forgets the demo once it is deleted, so that its name is free again', function (): void {
    Storage::fake('public')->put('logos/a.png', 'logo');
    $this->demo->update(['status' => DemoStatus::Deleting, 'logo_url' => 'https://example.com/storage/logos/a.png']);

    followDeletion($this->demo, 'in_progress', null)->assertReleased(FollowDemo::INTERVAL);
    expect(Demo::query()->count())->toBe(1);
    Storage::disk('public')->assertExists('logos/a.png');

    followDeletion($this->demo, 'completed', 'success')->assertNotReleased();
    expect(Demo::query()->count())->toBe(0);
    Storage::disk('public')->assertMissing('logos/a.png');
});

it('keeps a demo whose deletion failed, to be deleted again but not created again', function (): void {
    $this->demo->update(['status' => DemoStatus::Deleting]);

    followDeletion($this->demo, 'completed', 'failure')->assertNotReleased();

    expect($this->demo->refresh()->status)->toBe(DemoStatus::Failed)
        ->and($this->demo->failure)->toBe(DemoFailure::Deletion)
        ->and($this->creator->can('delete', $this->demo))->toBeTrue()
        ->and($this->creator->can('retry', $this->demo))->toBeFalse();
});

it('launches the deletion again after it failed', function (): void {
    $this->demo->update(['status' => DemoStatus::Failed, 'failure' => DemoFailure::Deletion]);
    $gitHub = gitHubDeletion();

    $this->actingAs($this->creator)->delete(route('demos.destroy', $this->demo))
        ->assertRedirect(route('demos.index'));

    expect($this->demo->refresh()->status)->toBe(DemoStatus::Deleting)
        ->and($this->demo->failure)->toBeNull()
        ->and($this->demo->run_id)->toBe(88);
    $gitHub->assertSent(fn (DispatchWorkflow $request): bool => str_ends_with($request->resolveEndpoint(), '/delete-demo.yml/dispatches'));
    Queue::assertPushed(FollowDemo::class, fn (FollowDemo $job): bool => $job->runId === 88);
});

it('refuses to launch a failed deletion again without the permission to delete', function (): void {
    $this->demo->update(['status' => DemoStatus::Failed, 'failure' => DemoFailure::Deletion]);
    $gitHub = gitHubDeletion();
    $viewer = User::factory()->withPermissions(PermissionName::ViewAllDemos)->create();

    $this->actingAs($viewer)->delete(route('demos.destroy', $this->demo))->assertForbidden();

    expect($this->demo->refresh()->status)->toBe(DemoStatus::Failed);
    $gitHub->assertNothingSent();
});

it('marks as failed a deletion that cannot be followed', function (): void {
    $this->demo->update(['status' => DemoStatus::Deleting]);

    (new FollowDemo($this->demo, 1))->failed(null);

    expect($this->demo->refresh()->failure)->toBe(DemoFailure::Deletion);
});
