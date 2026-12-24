<?php

use App\Actions\Monitoring\ReceiveAlerts;
use App\Actions\Monitoring\RefreshMonitoring;
use App\Enums\RoleName;
use App\Http\Integrations\Grafana\Requests\ListActiveAlerts;
use App\Http\Integrations\Grafana\Requests\QueryMeasures;
use App\Jobs\ReceiveMonitoringAlerts;
use App\Models\MonitoringAlert;
use App\Models\User;
use App\Notifications\MonitoringAlertChanged;
use App\Support\Monitoring\AlertReport;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Inertia\Testing\AssertableInertia as Assert;
use Saloon\Http\Faking\MockClient;
use Saloon\Http\Faking\MockResponse;

/*
 * Grafana's calls (POST /webhooks/grafana), and the push notifications they
 * give: one when a critical alert starts, one when it is over.
 */

beforeEach(function (): void {
    config(['services.grafana.webhook_secret' => 'webhook-secret-for-tests']);
    Notification::fake();
    $this->administrator = User::factory()->withRole(RoleName::Administrator)->create();
    $this->administrator->updatePushSubscription('https://push.example.test/send/admin', 'key', 'auth');
});

afterEach(fn () => MockClient::destroyGlobal());

/**
 * An alert of a call, as a real Grafana 13 sends it.
 *
 * @param  array<string, mixed>  $changes
 * @return array<string, mixed>
 */
function calledAlert(array $changes = []): array
{
    return array_replace_recursive([
        'status' => 'firing',
        'labels' => [
            'alertname' => 'Site injoignable', 'client' => 'atelier-martin', 'environment' => 'prod', 'grafana_folder' => 'Surveillance',
            'rule' => 'site-down', 'server' => 'vps-ovh.example.test', 'severity' => 'critical', 'site' => 'crm.example.test',
        ],
        'annotations' => ['summary' => 'crm.example.test ne répond plus', 'description' => 'ouvrir https://crm.example.test.'],
        'startsAt' => '2026-12-23T11:55:40Z',
        'endsAt' => '0001-01-01T00:00:00Z',
        'generatorURL' => 'https://grafana.example.test/alerting/grafana/site-down/view?orgId=1',
        'fingerprint' => '86a00c22d68f9c0b',
        'values' => ['A' => 0, 'C' => 1],
    ], $changes);
}

/**
 * @return array<string, mixed>
 */
function resolvedAlert(string $endsAt = '2026-12-23T12:05:40Z'): array
{
    return calledAlert(['status' => 'resolved', 'endsAt' => $endsAt]);
}

/**
 * Grafana calls, with the secret unless told otherwise; the job runs at once.
 *
 * @param  array<string, mixed>  ...$alerts
 */
function grafanaCalls(array ...$alerts): void
{
    test()->withToken('webhook-secret-for-tests')
        ->postJson(route('webhooks.grafana'), ['receiver' => 'destinataires', 'status' => 'firing', 'alerts' => array_values($alerts), 'version' => '1'])
        ->assertStatus(202);
}

describe('who may call', function (): void {
    it('refuses a call without the secret, or with a wrong one', function (?string $token): void {
        $request = $token === null ? $this : $this->withToken($token);

        $request->postJson(route('webhooks.grafana'), ['alerts' => [calledAlert()]])->assertUnauthorized();

        expect(MonitoringAlert::query()->count())->toBe(0);
        Notification::assertNothingSent();
    })->with([null, 'wrong', 'webhook-secret-for-test', '']);

    it('refuses every call when no secret is set, even an empty one', function (): void {
        config(['services.grafana.webhook_secret' => '']);

        $this->postJson(route('webhooks.grafana'), ['alerts' => [calledAlert()]])->assertUnauthorized();
        $this->withHeader('Authorization', 'Bearer ')->postJson(route('webhooks.grafana'), ['alerts' => [calledAlert()]])->assertUnauthorized();
    });

    it('needs neither a session nor a CSRF token, and opens none', function (): void {
        $this->withToken('webhook-secret-for-tests')
            ->postJson(route('webhooks.grafana'), ['alerts' => [calledAlert()]])
            ->assertStatus(202)
            ->assertCookieMissing(config()->string('session.cookie'));

        expect(app('router')->getRoutes()->getByName('webhooks.grafana')?->gatherMiddleware())->not->toContain('web');
    });

    it('limits the rate', function (): void {
        foreach (range(1, 60) as $call) {
            $this->postJson(route('webhooks.grafana'))->assertUnauthorized();
        }

        $this->postJson(route('webhooks.grafana'))->assertTooManyRequests();
    });
});

describe('what a call says', function (): void {
    it('refuses what is not a call of Grafana, in JSON', function (mixed $body): void {
        $this->withToken('webhook-secret-for-tests')->post(route('webhooks.grafana'), $body)->assertUnprocessable();

        expect(MonitoringAlert::query()->count())->toBe(0);
    })->with([
        'nothing' => [[]],
        'not a list' => [['alerts' => 'x']],
        'too many' => [fn () => ['alerts' => array_fill(0, 101, calledAlert())]],
        'unknown status' => [fn () => ['alerts' => [calledAlert(['status' => 'maybe'])]]],
        'bad fingerprint' => [fn () => ['alerts' => [calledAlert(['fingerprint' => '../etc'])]]],
        'no start' => [fn () => ['alerts' => [calledAlert(['startsAt' => 'hier peut-être'])]]],
    ]);

    it('is handled in the queue', function (): void {
        Queue::fake();

        grafanaCalls(calledAlert());

        Queue::assertPushed(ReceiveMonitoringAlerts::class, fn (ReceiveMonitoringAlerts $job): bool => $job->reports[0]->name === 'Site injoignable');
        expect(MonitoringAlert::query()->count())->toBe(0);
    });

    it('leaves out an alert without a severity it knows', function (): void {
        Queue::fake();

        grafanaCalls(calledAlert(['labels' => ['severity' => 'page']]));

        Queue::assertNothingPushed();
    });

    it('records the alert, its texts as plain text and cut', function (): void {
        grafanaCalls(calledAlert(['annotations' => ['summary' => "<script>alert(1)</script>\n\u{202E}suite", 'description' => str_repeat('a', 5000)]]));

        $alert = MonitoringAlert::query()->sole();
        expect($alert->summary)->toBe('<script>alert(1)</script> suite')
            ->and(mb_strlen((string) $alert->description))->toBe(AlertReport::TEXT_LENGTH)
            ->and($alert->client)->toBe('atelier-martin')
            ->and($alert->site)->toBe('crm.example.test')
            ->and($alert->started_at->toIso8601String())->toBe('2026-12-23T11:55:40+00:00');
    });
});

describe('push notifications', function (): void {
    it('are sent once when a critical alert starts, whatever the repeats', function (): void {
        grafanaCalls(calledAlert());
        grafanaCalls(calledAlert());
        grafanaCalls(calledAlert(['annotations' => ['summary' => 'crm.example.test ne répond toujours pas']]));

        Notification::assertSentToTimes($this->administrator, MonitoringAlertChanged::class, 1);
        Notification::assertSentTo($this->administrator, MonitoringAlertChanged::class, fn (MonitoringAlertChanged $sent): bool => ! $sent->resolved);
    });

    it('are sent once more when it is over, whatever the repeats', function (): void {
        grafanaCalls(calledAlert());
        grafanaCalls(resolvedAlert());
        grafanaCalls(resolvedAlert());

        Notification::assertSentToTimes($this->administrator, MonitoringAlertChanged::class, 2);
        Notification::assertSentTo($this->administrator, MonitoringAlertChanged::class, fn (MonitoringAlertChanged $sent): bool => $sent->resolved);
        expect(MonitoringAlert::query()->sole()->resolved_at?->toIso8601String())->toBe('2026-12-23T12:05:40+00:00');
    });

    it('start again when the alert does', function (): void {
        grafanaCalls(calledAlert());
        grafanaCalls(resolvedAlert());
        grafanaCalls(calledAlert(['startsAt' => '2026-12-23T15:00:00Z']));

        Notification::assertSentToTimes($this->administrator, MonitoringAlertChanged::class, 3);
        expect(MonitoringAlert::query()->current()->count())->toBe(1);

        // A late repeat of the first end says nothing of the second start.
        grafanaCalls(resolvedAlert());
        Notification::assertSentToTimes($this->administrator, MonitoringAlertChanged::class, 3);
        expect(MonitoringAlert::query()->current()->count())->toBe(1);
    });

    it('are not doubled nor lost when the reading of every minute saw the alert first', function (): void {
        config(['services.grafana.url' => 'https://grafana.example.test', 'services.grafana.token' => 'glsa_test']);
        $grafanaHas = function (array $alerts): void {
            MockClient::destroyGlobal();
            MockClient::global([
                QueryMeasures::class => MockResponse::make(['status' => 'success', 'data' => ['result' => []]]),
                ListActiveAlerts::class => MockResponse::make($alerts),
            ]);
            expect(app(RefreshMonitoring::class)->handle())->toBeNull();
        };

        $grafanaHas([[...calledAlert(), 'startsAt' => '2026-12-23T11:55:40.000Z', 'status' => ['state' => 'active']]]);
        Notification::assertNothingSent();
        grafanaCalls(calledAlert());
        Notification::assertSentToTimes($this->administrator, MonitoringAlertChanged::class, 1);

        $grafanaHas([]);
        Notification::assertSentToTimes($this->administrator, MonitoringAlertChanged::class, 1);
        grafanaCalls(resolvedAlert());
        Notification::assertSentToTimes($this->administrator, MonitoringAlertChanged::class, 2);
    });

    it('are never sent for a warning, nor for the end of an unknown alert', function (): void {
        grafanaCalls(calledAlert(['labels' => ['severity' => 'warning']]));
        grafanaCalls(calledAlert(['labels' => ['severity' => 'warning'], 'status' => 'resolved', 'endsAt' => '2026-12-23T12:05:40Z']));
        grafanaCalls(calledAlert(['fingerprint' => 'aaaa', 'status' => 'resolved', 'endsAt' => '2026-12-23T12:05:40Z']));

        Notification::assertNothingSent();
    });

    it('go to the active administrators with a subscribed browser only', function (): void {
        $deactivated = User::factory()->withRole(RoleName::Administrator)->create(['deactivated_at' => now()]);
        $deactivated->updatePushSubscription('https://push.example.test/send/left', 'key', 'auth');
        $salesperson = User::factory()->withRole(RoleName::Salesperson)->create();
        $salesperson->updatePushSubscription('https://push.example.test/send/sales', 'key', 'auth');
        // Sees the monitoring, but was not chosen for the alerts.
        $support = User::factory()->withRole(RoleName::Support)->create();
        $support->updatePushSubscription('https://push.example.test/send/support', 'key', 'auth');
        User::factory()->withRole(RoleName::Administrator)->create();

        grafanaCalls(calledAlert());

        Notification::assertCount(1);
        Notification::assertSentTo($this->administrator, MonitoringAlertChanged::class);
    });

    it('say what happens, and open the monitoring page', function (bool $resolved, string $title, string $body): void {
        $alert = MonitoringAlert::factory()->create();

        $message = (new MonitoringAlertChanged($alert, $resolved))->toWebPush($this->administrator)->toArray();

        expect($message['title'])->toBe($title)
            ->and($message['body'])->toBe($body)
            ->and($message['data'])->toBe(['url' => route('monitoring.index')]);
    })->with([
        [false, 'Alerte critique : Site injoignable', 'crm.example.com ne répond plus'],
        [true, 'Rétabli : Site injoignable', 'C’était : crm.example.com ne répond plus'],
    ]);
});

it('shows an alert of a call on the page before the next reading', function (): void {
    app(ReceiveAlerts::class)->handle([AlertReport::fromGrafana(calledAlert()) ?? throw new LogicException('not an alert')]);

    $this->actingAs($this->administrator)->get(route('monitoring.index'))
        ->assertInertia(fn (Assert $page) => $page->where('alerts.0.summary', 'crm.example.test ne répond plus'));
});
