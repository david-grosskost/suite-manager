<?php

use App\Actions\Clients\Scan\LaunchDueScans;
use App\Actions\Clients\Scan\StartClientScan;
use App\Actions\Clients\StartClientRun;
use App\Enums\ClientRetirementState;
use App\Enums\ClientScanStatus;
use App\Exceptions\ClientScanRefused;
use App\Http\Integrations\GitHub\Auth\GitHubCredentials;
use App\Http\Integrations\GitHub\Requests\DispatchWorkflow;
use App\Http\Integrations\GitHub\Requests\GetWorkflowRun;
use App\Jobs\FollowClientScan;
use App\Models\ClientRetirement;
use App\Models\ClientRun;
use App\Models\ClientScan;
use App\Models\ClientSnapshot;
use App\Models\User;
use App\Support\Clients\ScanSlot;
use Carbon\CarbonImmutable;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Queue;
use Saloon\Exceptions\Request\RequestException;
use Saloon\Http\Faking\MockClient;
use Saloon\Http\Faking\MockResponse;
use Saloon\Http\PendingRequest;
use Tests\Fakes\FakeGitHubCredentials;

/*
 * The scan of a client's image in production: launched, followed, and
 * launched again every week by clients:scan. GitHub is MockClient only.
 */

beforeEach(function (): void {
    $this->app->instance(GitHubCredentials::class, new FakeGitHubCredentials);
    config(['services.github.owner' => 'example']);

    // What GitHub answers, changed by the tests.
    $this->gitHub = (object) ['nextRun' => 500, 'run' => ['in_progress', null], 'refuses' => []];
    $state = $this->gitHub;

    $this->mock = MockClient::global([
        DispatchWorkflow::class => function (PendingRequest $request) use ($state): MockResponse {
            foreach ($state->refuses as $repository) {
                if (str_contains($request->getUrl(), "/{$repository}/")) {
                    return MockResponse::make(['message' => 'Not Found'], 404);
                }
            }

            $id = $state->nextRun++;

            return MockResponse::make(['workflow_run_id' => $id, 'html_url' => "https://github.com/example/runs/{$id}"]);
        },
        GetWorkflowRun::class => fn (): MockResponse => MockResponse::make([
            'id' => 500, 'name' => 'Scan', 'status' => $state->run[0], 'conclusion' => $state->run[1],
            'html_url' => 'https://github.com/example/runs/500', 'created_at' => '2026-12-26T09:00:00Z',
        ]),
    ]);
});

afterEach(fn () => MockClient::destroyGlobal());

/**
 * @param  array<string, mixed>  $attributes
 */
function deployedClient(string $repository = 'suitecrm-client-acme', array $attributes = []): ClientSnapshot
{
    return ClientSnapshot::factory()->create(['repository' => $repository, 'deployed_version' => 'v1.0.0', 'latest_release' => 'v1.1.0', ...$attributes]);
}

function followScan(ClientScan $scan): FollowClientScan
{
    $job = (new FollowClientScan($scan))->withFakeQueueInteractions();
    app()->call([$job, 'handle']);

    return $job;
}

describe('launching', function (): void {
    beforeEach(fn () => Queue::fake());

    it('scans the version in production, not the latest release', function (): void {
        $user = User::factory()->create();

        $scan = app(StartClientScan::class)->handle(deployedClient()->toState(), $user);

        expect($scan->only(['repository', 'version', 'user_id', 'run_id', 'run_url', 'status']))->toBe([
            'repository' => 'suitecrm-client-acme', 'version' => 'v1.0.0', 'user_id' => $user->id,
            'run_id' => 500, 'run_url' => 'https://github.com/example/runs/500', 'status' => ClientScanStatus::Running,
        ]);
        $this->mock->assertSent(fn (DispatchWorkflow $request): bool => $request->resolveEndpoint() === '/repos/example/suitecrm-client-acme/actions/workflows/scan.yml/dispatches'
            && $request->body()->all()['ref'] === 'main'
            && $request->body()->all()['inputs'] === ['version' => 'v1.0.0']);
        Queue::assertPushed(FollowClientScan::class, fn (FollowClientScan $job): bool => $job->scan->is($scan));
    });

    it('refuses a client that cannot be scanned', function (Closure $prepare, string $reason): void {
        $client = $prepare();

        expect(fn () => app(StartClientScan::class)->handle($client->toState()))->toThrow(ClientScanRefused::class, $reason);
        $this->mock->assertNothingSent();
        Queue::assertNothingPushed();
    })->with([
        'never deployed' => [fn () => deployedClient(attributes: ['deployed_version' => null]), 'jamais été déployé'],
        'a branch in production' => [fn () => deployedClient(attributes: ['deployed_version' => 'main']), 'pas une version publiée'],
        'being retired' => [function () {
            ClientRetirement::factory()->create(['state' => ClientRetirementState::Failed]);

            return deployedClient();
        }, 'en cours de retrait'],
        'already being scanned' => [function () {
            ClientScan::factory()->create();

            return deployedClient();
        }, 'déjà en cours'],
    ]);

    it('neither waits for a deployment nor blocks one', function (): void {
        ClientRun::factory()->create(['repository' => 'suitecrm-client-acme', 'environment' => 'production']);
        app(StartClientScan::class)->handle(deployedClient()->toState());
        ClientRun::query()->delete();

        expect(ClientScan::query()->running()->count())->toBe(1)
            ->and(StartClientRun::isBusy('suitecrm-client-acme', 'production'))->toBeFalse();
    });

    it('keeps no trace of a scan GitHub refused to launch', function (): void {
        $this->gitHub->refuses = ['suitecrm-client-acme'];

        expect(fn () => app(StartClientScan::class)->handle(deployedClient()->toState()))->toThrow(RequestException::class);
        expect(ClientScan::query()->count())->toBe(0);
        Queue::assertNothingPushed();
    });

    it('gives up a scan nothing follows any more', function (): void {
        $abandoned = ClientScan::factory()->create(['created_at' => now()->subHours(3)]);

        app(StartClientScan::class)->handle(deployedClient()->toState());

        expect($abandoned->refresh()->status)->toBe(ClientScanStatus::Lost)
            ->and(ClientScan::query()->running()->count())->toBe(1);
    });
});

describe('following', function (): void {
    it('reads the run again until it is over', function (): void {
        $scan = ClientScan::factory()->create();

        followScan($scan)->assertReleased(FollowClientScan::INTERVAL);

        expect($scan->refresh()->status)->toBe(ClientScanStatus::Running);
    });

    it('is lost when cancelled in GitHub', function (): void {
        $scan = ClientScan::factory()->create();
        $this->gitHub->run = ['completed', 'cancelled'];

        followScan($scan)->assertNotReleased();

        expect($scan->refresh()->status)->toBe(ClientScanStatus::Lost)
            ->and($scan->finished_at)->not->toBeNull();
    });

    it('is lost when it never ends', function (): void {
        $scan = ClientScan::factory()->create();

        (new FollowClientScan($scan))->failed(null);

        expect($scan->refresh()->status)->toBe(ClientScanStatus::Lost);
    });
});

describe('the weekly slots', function (): void {
    beforeEach(fn () => Queue::fake());

    it('gives each client its own fixed hour of the week', function (): void {
        $hours = array_map(fn (int $number): int => (new ScanSlot("suitecrm-client-{$number}"))->hour, range(1, 200));

        expect((new ScanSlot('suitecrm-client-acme'))->hour)->toBe((new ScanSlot('suitecrm-client-acme'))->hour)
            ->and(min($hours))->toBeGreaterThanOrEqual(0)
            ->and(max($hours))->toBeLessThan(168)
            ->and(count(array_unique($hours)))->toBeGreaterThan(80);
    });

    it('scans once the slot came, and only once', function (): void {
        deployedClient();
        $slot = CarbonImmutable::parse('2026-12-28 00:00:00')->addHours((new ScanSlot('suitecrm-client-acme'))->hour);
        ClientScan::factory()->failed()->create(['created_at' => $slot->subWeek()->addMinutes(7)]);

        $this->travelTo($slot->subMinute());
        expect(app(LaunchDueScans::class)->handle()['launched'])->toBe([]);

        $this->travelTo($slot->addMinutes(7));
        expect(app(LaunchDueScans::class)->handle()['launched'])->toBe(['suitecrm-client-acme']);
        ClientScan::query()->running()->update(['status' => ClientScanStatus::Failed]);

        $this->travelTo($slot->addHours(5));
        expect(app(LaunchDueScans::class)->handle()['launched'])->toBe([]);
    });

    it('catches up a slot missed, even the week before', function (): void {
        deployedClient();
        $slot = CarbonImmutable::parse('2026-12-28 00:00:00')->addHours((new ScanSlot('suitecrm-client-acme'))->hour);
        ClientScan::factory()->failed()->create(['created_at' => $slot->subWeek()->subMinute()]);

        $this->travelTo($slot->subMinute());

        expect(app(LaunchDueScans::class)->handle()['launched'])->toBe(['suitecrm-client-acme']);
    });

    it('launches a few per pass, the others at the next ones', function (): void {
        foreach (range(1, LaunchDueScans::MAX_LAUNCHES + 1) as $number) {
            deployedClient("suitecrm-client-c{$number}");
        }

        $first = app(LaunchDueScans::class)->handle()['launched'];
        $second = app(LaunchDueScans::class)->handle()['launched'];

        expect($first)->toHaveCount(LaunchDueScans::MAX_LAUNCHES)
            ->and($second)->toHaveCount(1)
            ->and(array_intersect($first, $second))->toBe([]);
    });

    it('goes on after a client in error or never deployed', function (): void {
        foreach (['bad1', 'bad2', 'bad3', 'good'] as $slug) {
            deployedClient("suitecrm-client-{$slug}");
        }
        deployedClient('suitecrm-client-new', ['deployed_version' => null]);
        $this->gitHub->refuses = ['suitecrm-client-bad1', 'suitecrm-client-bad2', 'suitecrm-client-bad3'];

        $this->artisan('clients:scan')->assertFailed();

        expect(ClientScan::query()->pluck('repository')->all())->toBe(['suitecrm-client-good']);
    });

    it('runs every hour, in production only', function (): void {
        $event = collect(app(Schedule::class)->events())->first(fn (Event $event): bool => str_contains((string) $event->command, 'clients:scan'));

        expect($event?->expression)->toBe('7 * * * *')
            ->and($event->environments)->toBe(['production']);
    });
});
