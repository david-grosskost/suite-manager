<?php

use App\Actions\Clients\Retire\EraseClientTraces;
use App\Actions\Clients\Scan\LaunchDueScans;
use App\Actions\Clients\Scan\PruneClientScans;
use App\Actions\Clients\Scan\ReadScanReport;
use App\Actions\Clients\Scan\StartClientScan;
use App\Actions\Clients\StartClientRun;
use App\Enums\ClientRetirementState;
use App\Enums\ClientScanFailure;
use App\Enums\ClientScanStatus;
use App\Enums\PermissionName;
use App\Enums\RoleName;
use App\Exceptions\ClientScanRefused;
use App\Http\Integrations\GitHub\Auth\GitHubCredentials;
use App\Http\Integrations\GitHub\Requests\DispatchWorkflow;
use App\Http\Integrations\GitHub\Requests\DownloadArtifact;
use App\Http\Integrations\GitHub\Requests\GetArtifactLocation;
use App\Http\Integrations\GitHub\Requests\GetWorkflowRun;
use App\Http\Integrations\GitHub\Requests\ListRunArtifacts;
use App\Jobs\FollowClientScan;
use App\Models\ClientRetirement;
use App\Models\ClientRun;
use App\Models\ClientScan;
use App\Models\ClientSnapshot;
use App\Models\User;
use App\Notifications\ClientVulnerable;
use App\Support\Clients\ScanSlot;
use Carbon\CarbonImmutable;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Inertia\Testing\AssertableInertia as Assert;
use Minishlink\WebPush\WebPush;
use NotificationChannels\WebPush\WebPushChannel;
use Saloon\Exceptions\Request\RequestException;
use Saloon\Http\Faking\MockClient;
use Saloon\Http\Faking\MockResponse;
use Saloon\Http\PendingRequest;
use Tests\Fakes\FakeGitHubCredentials;
use Tests\Fakes\FakeWebPush;

/*
 * The scan of a client's image in production: launched, followed, and
 * launched again every week by clients:scan. GitHub is MockClient only.
 */

beforeEach(function (): void {
    $this->app->instance(GitHubCredentials::class, new FakeGitHubCredentials);
    config(['services.github.owner' => 'example']);

    // What GitHub answers, changed by the tests.
    $this->gitHub = (object) [
        'nextRun' => 500,
        'run' => ['in_progress', null],
        'refuses' => [],
        'artifact' => ['id' => 9, 'name' => 'scan-report', 'size_in_bytes' => 343, 'expired' => false],
        'zip' => zipped(['scan-report.json' => scanReport()]),
    ];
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
        ListRunArtifacts::class => fn (): MockResponse => MockResponse::make(['total_count' => 1, 'artifacts' => $state->artifact === null ? [] : [$state->artifact]]),
        GetArtifactLocation::class => MockResponse::make('', 302, ['Location' => 'https://storage.example.net/scan-report.zip?sig=a%2Bb%3D']),
        DownloadArtifact::class => fn (): MockResponse => MockResponse::make($state->zip),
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

/**
 * What scan.yml of the devkit writes, for acme's v1.0.0.
 *
 * @param  array<string, mixed>  $changes
 */
function scanReport(array $changes = []): string
{
    return json_encode([
        'repository' => 'example/suitecrm-client-acme',
        'version' => '1.0.0',
        'image' => 'ghcr.io/example/suitecrm-client-acme:1.0.0',
        'scanned_at' => '2026-12-26T09:05:00Z',
        'status' => 'ok',
        'os' => ['critical' => 0, 'high' => 43],
        'libraries' => ['critical' => 1, 'high' => 13],
        'critical_fixable' => [],
        ...$changes,
    ], JSON_THROW_ON_ERROR);
}

/**
 * The changes of a report with these critical vulnerabilities.
 *
 * @return array<string, mixed>
 */
function criticalReport(string ...$ids): array
{
    return [
        'status' => 'critical',
        'os' => ['critical' => count($ids), 'high' => 43],
        'critical_fixable' => array_map(fn (string $id): array => [
            'id' => $id, 'package' => 'libssl3', 'installed' => '3.0.1', 'fixed' => '3.0.2', 'title' => 'openssl: <b>a flaw</b>',
        ], $ids),
    ];
}

/**
 * @param  array<string, string>  $files
 */
function zipped(array $files): string
{
    $path = stream_get_meta_data($file = tmpfile())['uri'];
    $zip = new ZipArchive;
    $zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE);
    foreach ($files as $name => $contents) {
        $zip->addFromString($name, $contents);
    }
    $zip->close();

    return (string) file_get_contents($path);
}

/**
 * Follows a scan whose run is over with this report.
 *
 * @param  array<string, mixed>  $report
 */
function endScan(array $report = [], string $conclusion = 'success'): ClientScan
{
    test()->gitHub->run = ['completed', $conclusion];
    test()->gitHub->zip = zipped(['scan-report.json' => scanReport($report)]);
    $scan = ClientScan::factory()->create();
    followScan($scan)->assertNotReleased();

    return $scan->refresh();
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

describe('the verdict', function (): void {
    it('is clean without a critical vulnerability to fix', function (): void {
        $scan = endScan();

        expect($scan->status)->toBe(ClientScanStatus::Clean)
            ->and($scan->critical_count)->toBe(0)
            ->and($scan->failure)->toBeNull()
            ->and($scan->report)->toBe([
                'scanned_at' => '2026-12-26T09:05:00Z',
                'os' => ['critical' => 0, 'high' => 43],
                'libraries' => ['critical' => 1, 'high' => 13],
                'critical' => [],
            ]);
    });

    it('is critical with one, though the run failed', function (): void {
        $scan = endScan(criticalReport('CVE-2026-1', 'CVE-2026-2'), 'failure');

        expect($scan->status)->toBe(ClientScanStatus::Critical)
            ->and($scan->critical_count)->toBe(2)
            ->and($scan->criticalIds())->toBe(['CVE-2026-1', 'CVE-2026-2']);
    });

    it('is a failed scan, never a vulnerability, when « critical » lists nothing', function (): void {
        $scan = endScan(['status' => 'critical'], 'failure');

        expect($scan->status)->toBe(ClientScanStatus::Failed)
            ->and($scan->failure)->toBe(ClientScanFailure::Broken)
            ->and($scan->report)->toBeNull();
    });

    it('is a failed scan without a report', function (?array $artifact): void {
        $this->gitHub->artifact = $artifact;

        $scan = endScan([], 'failure');

        expect($scan->status)->toBe(ClientScanStatus::Failed)
            ->and($scan->failure)->toBe(ClientScanFailure::Missing);
    })->with([
        'none' => [null],
        'expired' => [['id' => 9, 'name' => 'scan-report', 'size_in_bytes' => 343, 'expired' => true]],
    ]);

    it('is a failed scan with a report it cannot trust', function (array $changes): void {
        $scan = endScan($changes);

        expect($scan->status)->toBe(ClientScanStatus::Failed)
            ->and($scan->failure)->toBe(ClientScanFailure::Invalid);
    })->with([
        'another client' => [['repository' => 'example/suitecrm-client-other']],
        'another owner' => [['repository' => 'someone/suitecrm-client-acme']],
        'another version' => [['version' => '1.1.0']],
        'an unknown status' => [['status' => 'fine']],
        'a count that is not one' => [['os' => ['critical' => 'none', 'high' => 0]]],
        'a list of something else' => [['critical_fixable' => ['CVE-2026-1']]],
        'a missing list' => [['critical_fixable' => null]],
    ]);

    it('is a failed scan with a zip that is not one, or too big', function (Closure $zip): void {
        $this->gitHub->run = ['completed', 'success'];
        $this->gitHub->zip = $zip();
        $scan = ClientScan::factory()->create();

        followScan($scan);

        expect($scan->refresh()->status)->toBe(ClientScanStatus::Failed)
            ->and($scan->failure)->toBe(ClientScanFailure::Invalid);
    })->with([
        'not a zip' => [fn (): string => 'hello'],
        'empty' => [fn (): string => ''],
        'without the report' => [fn (): string => zipped(['other.json' => '{}'])],
        'not JSON' => [fn (): string => zipped(['scan-report.json' => 'hello'])],
        'more than announced' => [fn (): string => str_repeat('x', ReadScanReport::MAX_BYTES + 1)],
        'a zip bomb' => [fn (): string => zipped(['scan-report.json' => str_repeat(' ', 20 * ReadScanReport::MAX_BYTES)])],
    ]);

    it('does not download an artifact announced too big', function (): void {
        $this->gitHub->artifact = ['id' => 9, 'name' => 'scan-report', 'size_in_bytes' => ReadScanReport::MAX_BYTES + 1, 'expired' => false];

        expect(endScan()->failure)->toBe(ClientScanFailure::Invalid);
        $this->mock->assertNotSent(GetArtifactLocation::class);
        $this->mock->assertNotSent(DownloadArtifact::class);
    });

    it('never sends the GitHub token to the domain of the download', function (): void {
        endScan();

        $sent = collect($this->mock->getRecordedResponses())->map->getPendingRequest()->keyBy(fn (PendingRequest $request): string => class_basename($request->getRequest()));
        $download = $sent['DownloadArtifact'];

        expect($sent['GetArtifactLocation']->headers()->get('Authorization'))->not->toBeNull()
            ->and($sent['GetArtifactLocation']->config()->get('allow_redirects'))->toBeFalse()
            ->and((string) $download->createPsrRequest()->getUri())->toBe('https://storage.example.net/scan-report.zip?sig=a%2Bb%3D')
            ->and($download->createPsrRequest()->hasHeader('Authorization'))->toBeFalse()
            ->and($download->config()->get('allow_redirects'))->toBeFalse();
    });

    it('tries again when GitHub fails to give the report', function (): void {
        $this->mock->addResponse(MockResponse::make(['message' => 'Server Error'], 500), ListRunArtifacts::class);
        $this->gitHub->run = ['completed', 'success'];
        $scan = ClientScan::factory()->create();

        expect(fn () => followScan($scan))->toThrow(RequestException::class);
        expect($scan->refresh()->status)->toBe(ClientScanStatus::Running);
    });
});

describe('the scans kept', function (): void {
    it('are the last ten of each client, and the last valid result', function (): void {
        $other = ClientScan::factory()->failed()->create(['repository' => 'suitecrm-client-other']);
        ClientScan::factory()->found()->create();
        $valid = ClientScan::factory()->found('CVE-2026-1')->create();
        $failed = ClientScan::factory()->failed()->count(12)->create();

        app(PruneClientScans::class)->handle('suitecrm-client-acme');

        expect(ClientScan::query()->orderBy('id')->pluck('id')->all())->toBe([$other->id, $valid->id, ...$failed->pluck('id')->slice(2)->all()]);
    });

    it('go with the client when it is retired', function (): void {
        $other = ClientScan::factory()->create(['repository' => 'suitecrm-client-other']);
        $scan = ClientScan::factory()->create();

        app(EraseClientTraces::class)->handle(ClientRetirement::factory()->create());
        (new FollowClientScan($scan))->failed(null);

        expect(ClientScan::query()->pluck('id')->all())->toBe([$other->id]);
    });
});

describe('the notification', function (): void {
    beforeEach(function (): void {
        $this->admin = User::factory()->administrator()->create();
        $this->admin->updatePushSubscription('https://push.example.test/admin', 'key', 'auth');
    });

    it('goes once to the active administrators who subscribed', function (): void {
        Notification::fake();
        $deactivated = User::factory()->administrator()->create(['deactivated_at' => now()]);
        $deactivated->updatePushSubscription('https://push.example.test/gone', 'key', 'auth');
        $salesperson = User::factory()->salesperson()->create();
        $salesperson->updatePushSubscription('https://push.example.test/sales', 'key', 'auth');
        // Chosen for the alerts, but without the page they open.
        $elsewhere = User::factory()->withPermissions(PermissionName::ReceiveAlerts, PermissionName::ViewMonitoring)->create();
        $elsewhere->updatePushSubscription('https://push.example.test/elsewhere', 'key', 'auth');
        User::factory()->administrator()->create();

        endScan(criticalReport('CVE-2026-1'), 'failure');

        Notification::assertSentTo($this->admin, ClientVulnerable::class);
        Notification::assertCount(1);

        // The same one a week later, even after a scan that failed.
        endScan(['status' => 'critical'], 'failure');
        endScan(criticalReport('CVE-2026-1'), 'failure');
        Notification::assertCount(1);
    });

    it('is sent again for a new vulnerability, or one that came back', function (): void {
        Notification::fake();
        endScan(criticalReport('CVE-2026-1'), 'failure');

        endScan(criticalReport('CVE-2026-1', 'CVE-2026-2'), 'failure');
        Notification::assertCount(2);

        // One fewer: nothing new.
        endScan(criticalReport('CVE-2026-2'), 'failure');
        Notification::assertCount(2);

        endScan();
        endScan(criticalReport('CVE-2026-2'), 'failure');
        Notification::assertCount(3);
    });

    it('names the client and opens its page', function (): void {
        $push = new FakeWebPush;
        $this->app->when(WebPushChannel::class)->needs(WebPush::class)->give(fn (): WebPush => $push);
        deployedClient(attributes: ['name' => 'Acme Industries']);

        endScan(criticalReport('CVE-2026-1', 'CVE-2026-2'), 'failure');

        expect($push->sent)->toHaveCount(1)
            ->and($push->sent[0]['payload']['title'])->toBe('Faille critique : Acme Industries')
            ->and($push->sent[0]['payload']['body'])->toBe('2 failles critiques à corriger dans la version v1.0.0.')
            ->and($push->sent[0]['payload']['data']['url'])->toBe(route('clients.show', 'acme'));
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

describe('« Scanner maintenant »', function (): void {
    beforeEach(fn () => Queue::fake());

    it('launches the scan in the name of the person', function (): void {
        deployedClient();
        $user = User::factory()->withPermissions(PermissionName::ViewClients, PermissionName::ScanClients)->create();

        $this->actingAs($user)->post(route('clients.scan.store', 'acme'))
            ->assertRedirect(route('clients.show', 'acme'))
            ->assertInertiaFlash('success', __('clients.scans.launched'));

        expect(ClientScan::query()->sole()->user_id)->toBe($user->id);
    });

    it('is refused without the permission', function (): void {
        deployedClient();
        $viewer = User::factory()->withPermissions(PermissionName::ViewClients)->create();

        $this->actingAs($viewer)->post(route('clients.scan.store', 'acme'))->assertForbidden();
        $this->actingAs($viewer)->get(route('clients.show', 'acme'))->assertInertia(fn (Assert $page) => $page->where('can.scan', false));

        expect(ClientScan::query()->count())->toBe(0);
    });

    it('is given to the roles that deploy the clients', function (RoleName $role): void {
        expect(in_array(PermissionName::ScanClients, $role->permissions(), true))
            ->toBe(in_array(PermissionName::DeployClients, $role->permissions(), true));
    })->with(RoleName::cases());

    it('says why it cannot, or that GitHub refused', function (): void {
        $user = User::factory()->administrator()->create();
        $snapshot = deployedClient(attributes: ['deployed_version' => null]);

        $this->actingAs($user)->post(route('clients.scan.store', 'acme'))
            ->assertInertiaFlash('error', __('clients.scans.errors.never_deployed'));

        $snapshot->update(['deployed_version' => 'v1.0.0']);
        $this->gitHub->refuses = ['suitecrm-client-acme'];
        $this->post(route('clients.scan.store', 'acme'))->assertRedirect(route('clients.show', 'acme'));

        expect(session('inertia.flash_data.error'))->toContain('Not Found')
            ->and(ClientScan::query()->count())->toBe(0);
    });

    it('answers 404 for an unknown client', function (): void {
        $this->actingAs(User::factory()->administrator()->create())->post(route('clients.scan.store', 'nobody'))->assertNotFound();
    });
});

describe('the clients list', function (): void {
    beforeEach(function (): void {
        $this->actingAs(User::factory()->administrator()->create());
    });

    /**
     * @return array<string, mixed>
     */
    function securityInList(): array
    {
        return test()->getJson(route('clients.data', ['draw' => 1, 'start' => 0, 'length' => 10]))->assertOk()->json('data.0.security');
    }

    it('shows the light of the latest scan', function (Closure $scans, array $expected): void {
        $this->travelTo('2026-12-28 09:00:00');
        deployedClient();
        $scans();

        expect(securityInList())->toBe($expected);
    })->with([
        'never scanned' => [fn () => null, ['state' => 'never', 'label' => 'Jamais scanné', 'former' => null]],
        'clean' => [fn () => ClientScan::factory()->found()->create(), ['state' => 'clean', 'label' => 'Aucune faille critique du système', 'former' => null]],
        'one' => [fn () => ClientScan::factory()->found('CVE-2026-1')->create(), ['state' => 'critical', 'label' => '1 faille critique', 'former' => null]],
        'running after a result' => [function (): void {
            ClientScan::factory()->found('CVE-2026-1', 'CVE-2026-2')->create();
            ClientScan::factory()->create();
        }, ['state' => 'running', 'label' => 'Scan en cours', 'former' => 'Dernier résultat : 2 failles critiques (28/12/2026)']],
        'failed after a result' => [function (): void {
            ClientScan::factory()->found()->create();
            ClientScan::factory()->failed()->create();
        }, ['state' => 'failed', 'label' => 'Dernier scan en échec', 'former' => 'Dernier résultat : Aucune faille critique du système (28/12/2026)']],
    ]);

    it('reads as many queries for ten clients as for one, and nothing in GitHub', function (): void {
        $queries = function (): int {
            DB::flushQueryLog();
            DB::enableQueryLog();
            securityInList();

            return count(DB::getQueryLog());
        };
        deployedClient();
        ClientScan::factory()->found()->create();
        $queries();
        $one = $queries();

        foreach (range(1, 9) as $number) {
            deployedClient("suitecrm-client-c{$number}");
            ClientScan::factory()->found('CVE-2026-1')->create(['repository' => "suitecrm-client-c{$number}"]);
        }

        expect($queries())->toBe($one);
        $this->mock->assertNothingSent();
    });
});

describe('the « Sécurité » tab', function (): void {
    beforeEach(function (): void {
        Queue::fake();
        $this->actingAs(User::factory()->administrator()->create());
    });

    /**
     * @return array<string, mixed>
     */
    function securityTab(): array
    {
        $tab = [];
        test()->get(route('clients.show', 'acme'))->assertInertia(function (Assert $page) use (&$tab): void {
            $tab = $page->toArray()['props']['security'];
        });

        return $tab;
    }

    it('shows the last valid result, its vulnerabilities and the scans', function (): void {
        deployedClient();
        endScan([...criticalReport('CVE-2026-1', 'DSA-6001-1'), 'scanned_at' => now()->format('Y-m-d\TH:i:s\Z')], 'failure');

        $tab = securityTab();

        expect($tab['result'])->toMatchArray([
            'version' => 'v1.0.0',
            'outdated' => false,
            'old' => false,
            'os' => ['critical' => 2, 'high' => 43],
            'libraries' => ['critical' => 1, 'high' => 13],
        ])
            ->and($tab['result']['critical'][0])->toEqual([
                'id' => 'CVE-2026-1', 'url' => 'https://avd.aquasec.com/nvd/cve-2026-1', 'package' => 'libssl3',
                'installed' => '3.0.1', 'fixed' => '3.0.2', 'title' => 'openssl: <b>a flaw</b>',
            ])
            ->and($tab['result']['critical'][1]['url'])->toBeNull()
            ->and($tab['failure'])->toBeNull()
            ->and($tab['refusal'])->toBeNull()
            ->and($tab['history'])->toHaveCount(1)
            ->and($tab['history'][0])->toMatchArray(['status' => 'critical', 'launched_by' => null, 'html_url' => ClientScan::query()->sole()->run_url]);
    });

    it('warns of a result that is old, or about another version', function (): void {
        deployedClient(attributes: ['deployed_version' => 'v1.1.0']);
        ClientScan::factory()->found()->create();

        expect(securityTab()['result'])->toMatchArray(['outdated' => true, 'old' => false]);

        $this->travel(11)->days();
        expect(securityTab()['result']['old'])->toBeTrue();
    });

    it('keeps the last valid result under a scan that failed, then under one at work', function (): void {
        deployedClient();
        ClientScan::factory()->found('CVE-2026-1')->create();
        ClientScan::factory()->failed()->create();

        $failed = securityTab();
        expect($failed['failure']['reason'])->toBe('Le scan n’a laissé aucun rapport.')
            ->and($failed['result']['critical'])->toHaveCount(1)
            ->and($failed['scanning'])->toBeFalse();

        ClientScan::factory()->create();
        expect(securityTab())->toMatchArray(['scanning' => true, 'result' => $failed['result']]);
    });

    it('says why a client cannot be scanned', function (): void {
        deployedClient(attributes: ['deployed_version' => null]);

        expect(securityTab())->toMatchArray(['refusal' => __('clients.scans.errors.never_deployed'), 'result' => null, 'history' => []]);
    });
});
