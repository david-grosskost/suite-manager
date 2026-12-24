<?php

use App\Actions\Monitoring\RefreshMonitoring;
use App\Enums\MonitoringState;
use App\Enums\PermissionName;
use App\Enums\RoleName;
use App\Http\Integrations\Grafana\Requests\ListActiveAlerts;
use App\Http\Integrations\Grafana\Requests\QueryBackups;
use App\Http\Integrations\Grafana\Requests\QueryMeasures;
use App\Models\ClientSnapshot;
use App\Models\MonitoredServer;
use App\Models\MonitoredSite;
use App\Models\MonitoringAlert;
use App\Models\Role;
use App\Models\Server;
use App\Models\User;
use App\Support\Monitoring\MonitoringReading;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Inertia\Testing\AssertableInertia as Assert;
use Saloon\Exceptions\Request\FatalRequestException;
use Saloon\Http\Faking\MockClient;
use Saloon\Http\Faking\MockResponse;
use Saloon\Http\PendingRequest;

/*
 * Hébergement › Surveillance: the state of the servers and the sites and the
 * alerts, read in Grafana (a MockClient, with answers of the shape of a real
 * Grafana 13) and recorded; the pages read the database only.
 */

beforeEach(function (): void {
    config([
        'services.grafana.url' => 'https://grafana.example.test/',
        'services.grafana.token' => 'glsa_test',
        'services.grafana.webhook_secret' => null,
    ]);
    $this->user = User::factory()->administrator()->create();
});

afterEach(fn () => MockClient::destroyGlobal());

/**
 * A measure, as Prometheus answers it.
 *
 * @param  array<string, string>  $labels
 * @return array<string, mixed>
 */
function measure(string $name, string $value, array $labels): array
{
    return ['metric' => ['__name__' => "monitoring:{$name}", ...$labels], 'value' => [1798028086.639, $value]];
}

/**
 * The measures of a server in good health and of a client's site on it.
 *
 * @return list<array<string, mixed>>
 */
function healthyMeasures(string $server = 'vps-ovh.example.test', string $client = 'atelier-martin'): array
{
    $site = ['server' => $server, 'client' => $client, 'environment' => 'prod', 'site' => "{$client}.example.test"];

    return [
        measure('server_expected', '1', ['server' => $server]),
        measure('server_up', '1', ['server' => $server]),
        measure('server_cpu:ratio', '0.125', ['server' => $server]),
        measure('server_memory:ratio', '0.5387', ['server' => $server]),
        measure('server_disk:ratio', '0.42', ['server' => $server]),
        measure('site_up', '1', $site),
        measure('site_duration:seconds', '0.2146517', $site),
        measure('site_certificate:days', '61.99', $site),
    ];
}

/**
 * An alert under way, as Grafana's Alertmanager lists it.
 *
 * @param  array<string, string>  $labels
 * @return array<string, mixed>
 */
function activeAlert(array $labels, string $summary = 'Quelque chose ne va pas', string $fingerprint = '86a00c22d68f9c0b'): array
{
    return [
        'annotations' => ['__orgId__' => '1', 'summary' => $summary, 'description' => 'regarder.'],
        'endsAt' => '2026-12-23T12:16:30.000Z',
        'fingerprint' => $fingerprint,
        'receivers' => [['name' => 'destinataires']],
        'startsAt' => '2026-12-23T12:10:30.000Z',
        'status' => ['inhibitedBy' => [], 'silencedBy' => [], 'state' => 'active'],
        'labels' => ['alertname' => 'Alerte', 'grafana_folder' => 'Surveillance', 'severity' => 'critical', ...$labels],
    ];
}

/**
 * What Grafana answers from now on.
 *
 * @param  list<array<string, mixed>>  $measures
 * @param  list<array<string, mixed>>  $alerts
 */
function grafanaAnswers(array $measures, array $alerts = []): MockClient
{
    MockClient::destroyGlobal();

    return MockClient::global([
        QueryMeasures::class => MockResponse::make(['status' => 'success', 'data' => ['resultType' => 'vector', 'result' => $measures]]),
        ListActiveAlerts::class => MockResponse::make($alerts),
        QueryBackups::class => MockResponse::make(['status' => 'success', 'data' => ['resultType' => 'vector', 'result' => []]]),
    ]);
}

function readGrafana(): ?string
{
    return app(RefreshMonitoring::class)->handle();
}

describe('without settings', function (): void {
    beforeEach(fn () => config(['services.grafana.url' => null, 'services.grafana.token' => null]));

    it('says so, and shows no light that is not « inconnu »', function (): void {
        Server::factory()->create();

        $this->actingAs($this->user)->get(route('monitoring.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Monitoring/Index')
                ->where('configured', false)
                ->where('servers.0.state', 'unknown'));
    });

    it('asks nothing to Grafana, by hand or every minute', function (): void {
        $grafana = grafanaAnswers([]);

        $this->artisan('monitoring:refresh')->assertSuccessful();
        $this->actingAs($this->user)->post(route('monitoring.refresh'))
            ->assertRedirect(route('monitoring.index'))
            ->assertInertiaFlash('error', 'La surveillance n’est pas configurée.');

        $grafana->assertNothingSent();
    });
});

describe('reading Grafana', function (): void {
    it('asks for everything in two requests, with the token', function (): void {
        $grafana = grafanaAnswers(healthyMeasures());

        expect(readGrafana())->toBeNull();

        $grafana->assertSentCount(2);
        $grafana->assertSent(fn ($request, $response): bool => $request instanceof QueryMeasures
            && $response->getPendingRequest()->getUrl() === 'https://grafana.example.test/api/datasources/proxy/uid/prometheus/api/v1/query'
            && $response->getPendingRequest()->headers()->get('Authorization') === 'Bearer glsa_test');
    });

    it('records the servers and the sites', function (): void {
        grafanaAnswers(healthyMeasures());
        readGrafana();

        $server = MonitoredServer::query()->sole();
        $site = MonitoredSite::query()->sole();

        expect($server->host)->toBe('vps-ovh.example.test')
            ->and($server->up)->toBeTrue()
            ->and($server->cpu)->toBe(0.125)
            ->and($server->disk)->toBe(0.42)
            ->and($site->client)->toBe('atelier-martin')
            ->and($site->up)->toBeTrue()
            ->and($site->duration_ms)->toBe(215)
            ->and($site->certificate_days)->toBe(61);
    });

    it('forgets what Grafana no longer has, and ends the alerts that are over', function (): void {
        grafanaAnswers(healthyMeasures('vps-old.example.test'), [activeAlert(['server' => 'vps-old.example.test'])]);
        readGrafana();
        expect(MonitoringAlert::query()->current()->count())->toBe(1);

        grafanaAnswers(healthyMeasures());
        readGrafana();

        expect(MonitoredServer::query()->pluck('host')->all())->toBe(['vps-ovh.example.test'])
            ->and(MonitoringAlert::query()->current()->count())->toBe(0)
            ->and(MonitoringAlert::query()->count())->toBe(1);
    });

    it('takes « NaN » for no measure', function (): void {
        grafanaAnswers([measure('server_up', '1', ['server' => 'vps-ovh.example.test']), measure('server_cpu:ratio', 'NaN', ['server' => 'vps-ovh.example.test'])]);
        readGrafana();

        expect(MonitoredServer::query()->sole()->cpu)->toBeNull();
    });

    it('keeps what was recorded when Grafana fails, and says why without the token', function (MockResponse $answer, string $reason): void {
        grafanaAnswers(healthyMeasures());
        readGrafana();
        MockClient::destroyGlobal();
        MockClient::global([$answer]);

        $this->artisan('monitoring:refresh')->assertFailed();

        expect(MonitoredServer::query()->count())->toBe(1)
            ->and(app(MonitoringReading::class)->failure())->toBe($reason)
            ->and($reason)->not->toContain('glsa_test');
    })->with([
        'silent' => [fn () => MockResponse::make()->throw(fn (PendingRequest $request) => new FatalRequestException(new RuntimeException('timed out'), $request)), 'Grafana ne répond pas.'],
        'token refused' => [fn () => MockResponse::make(['message' => 'Unauthorized'], 401), 'Grafana refuse le jeton (erreur 401).'],
        'in error' => [fn () => MockResponse::make('Bad Gateway', 502), 'Grafana a répondu par une erreur (502).'],
        'not Prometheus' => [fn () => MockResponse::make(['status' => 'success', 'data' => null]), 'La réponse de Grafana n’a pas pu être lue.'],
    ]);

    it('runs every minute, in production only', function (): void {
        $event = collect(app(Schedule::class)->events())
            ->sole(fn (Event $event): bool => str_contains((string) $event->command, 'monitoring:refresh'));

        expect($event->expression)->toBe('* * * * *')
            ->and($event->environments)->toBe(['production']);
    });
});

describe('the page', function (): void {
    it('shows each server, each client and the alerts', function (): void {
        $server = Server::factory()->create(['name' => 'OVH', 'host' => 'VPS-OVH.example.test']);
        ClientSnapshot::factory()->create(['repository' => 'suitecrm-client-atelier-martin', 'name' => 'Atelier Martin']);
        grafanaAnswers(healthyMeasures(), [activeAlert(['server' => 'vps-ovh.example.test', 'severity' => 'warning'], 'Disque rempli à 82%')]);
        readGrafana();
        $grafana = grafanaAnswers([]);

        $this->actingAs($this->user)->get(route('monitoring.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('configured', true)
                ->where('current', true)
                ->where('grafanaUrl', 'https://grafana.example.test')
                ->has('servers', 1)
                ->where('servers.0.name', 'OVH')
                ->where('servers.0.server_id', $server->id)
                ->where('servers.0.state', 'warning')
                ->where('servers.0.label', 'Attention')
                ->where('servers.0.cpu', 0.125)
                ->has('sites', 1)
                ->where('sites.0.name', 'Atelier Martin')
                ->where('sites.0.client_slug', 'atelier-martin')
                ->where('sites.0.state', 'ok')
                ->where('sites.0.duration_ms', 215)
                ->has('alerts', 1)
                ->where('alerts.0.summary', 'Disque rempli à 82%')
                ->where('alerts.0.severity', 'warning')
                ->where('alerts.0.started_at', '2026-12-23T12:10:30+00:00'));

        // The page itself never reads Grafana.
        $grafana->assertNothingSent();
    });

    it('shows a server and a client the suite-manager does not know, and « inconnu » for those Grafana does not', function (): void {
        Server::factory()->create(['name' => 'Nouveau', 'host' => 'vps-new.example.test']);
        ClientSnapshot::factory()->create(['repository' => 'suitecrm-client-dupont']);
        ClientSnapshot::factory()->create(['repository' => 'suitecrm-client-never-deployed', 'deployed_version' => null]);
        grafanaAnswers([...healthyMeasures(), measure('site_up', '1', ['server' => 'vps-ovh.example.test', 'site' => 'suite-manager.example.test'])]);
        readGrafana();

        $this->actingAs($this->user)->get(route('monitoring.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->has('servers', 2)
                ->where('servers.0.name', 'Nouveau')
                ->where('servers.0.state', 'unknown')
                ->where('servers.1.name', 'vps-ovh.example.test')
                ->where('servers.1.server_id', null)
                ->where('servers.1.state', 'ok')
                ->has('sites', 3)
                ->where('sites.0.name', 'dupont')
                ->where('sites.0.state', 'unknown')
                ->where('sites.1.name', 'atelier-martin')
                ->where('sites.1.client_slug', null)
                ->where('sites.1.state', 'ok')
                ->where('sites.2.name', 'suite-manager.example.test')
                ->where('sites.2.state', 'ok'));
    });

    it('turns every light to « inconnu » when Grafana is silent or the data too old', function (Closure $happens): void {
        Server::factory()->create(['host' => 'vps-ovh.example.test']);
        grafanaAnswers(healthyMeasures());
        readGrafana();
        $happens();

        $this->actingAs($this->user)->get(route('monitoring.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('current', false)
                ->where('servers.0.state', 'unknown')
                ->where('sites.0.state', 'unknown'));
    })->with([
        'silent' => [function (): void {
            MockClient::destroyGlobal();
            MockClient::global([MockResponse::make('', 503)]);
            readGrafana();
        }],
        'too old' => [fn () => test()->travel(6)->minutes()],
        'cache lost' => [fn () => cache()->flush()],
    ]);

    it('still trusts data of four minutes', function (): void {
        Server::factory()->create(['host' => 'vps-ovh.example.test']);
        grafanaAnswers(healthyMeasures());
        readGrafana();
        $this->travel(4)->minutes();

        $this->actingAs($this->user)->get(route('monitoring.index'))
            ->assertInertia(fn (Assert $page) => $page->where('servers.0.state', 'ok'));
    });

    it('is « problème » for a site down, a silent server or a critical alert', function (array $measures, array $alerts, string $server, string $site): void {
        ClientSnapshot::factory()->create(['repository' => 'suitecrm-client-atelier-martin']);
        Server::factory()->create(['host' => 'vps-ovh.example.test']);
        grafanaAnswers($measures, $alerts);
        readGrafana();

        $this->actingAs($this->user)->get(route('monitoring.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('servers.0.state', $server)
                ->where('sites.0.state', $site));
    })->with([
        'site down' => [
            fn () => [measure('server_up', '1', ['server' => 'vps-ovh.example.test']), measure('site_up', '0', ['server' => 'vps-ovh.example.test', 'client' => 'atelier-martin', 'environment' => 'prod', 'site' => 'x.test'])],
            [], 'ok', 'problem',
        ],
        'server silent, its sites no longer tested' => [
            fn () => [measure('server_up', '0', ['server' => 'vps-ovh.example.test'])],
            [], 'problem', 'unknown',
        ],
        'critical alert of a client' => [
            fn () => healthyMeasures(),
            fn () => [activeAlert(['server' => 'vps-ovh.example.test', 'client' => 'atelier-martin', 'environment' => 'prod'])],
            'ok', 'problem',
        ],
        'alert of its staging' => [
            fn () => healthyMeasures(),
            fn () => [activeAlert(['server' => 'vps-ovh.example.test', 'client' => 'staging-atelier-martin', 'environment' => 'staging'])],
            'ok', 'ok',
        ],
    ]);

    it('reads Grafana at once with « Actualiser »', function (): void {
        grafanaAnswers(healthyMeasures());

        $this->actingAs($this->user)->post(route('monitoring.refresh'))
            ->assertRedirect(route('monitoring.index'))
            ->assertInertiaFlash('success', 'La surveillance est à jour.');

        expect(MonitoredServer::query()->count())->toBe(1);
    });
});

describe('the same light elsewhere', function (): void {
    it('is on the page of the server', function (): void {
        $server = Server::factory()->create(['host' => 'vps-ovh.example.test']);
        grafanaAnswers(healthyMeasures());
        readGrafana();

        $this->actingAs($this->user)->get(route('servers.edit', $server))
            ->assertInertia(fn (Assert $page) => $page
                ->where('monitoring.state', MonitoringState::Ok->value)
                ->where('monitoring.memory', 0.5387));
    });

    it('is on the page of the client', function (): void {
        ClientSnapshot::factory()->create(['repository' => 'suitecrm-client-atelier-martin']);
        grafanaAnswers(healthyMeasures());
        readGrafana();

        $this->actingAs($this->user)->get(route('clients.show', 'atelier-martin'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('monitoring.state', MonitoringState::Ok->value)
                ->where('monitoring.duration_ms', 215));
    });
});

describe('the permission', function (): void {
    it('is given to every role but the salespeople', function (RoleName $role): void {
        expect(in_array(PermissionName::ViewMonitoring, $role->permissions(), true))->toBe($role !== RoleName::Salesperson);
    })->with(RoleName::cases());

    it('is required, for the page and its card elsewhere', function (): void {
        $server = Server::factory()->create();
        ClientSnapshot::factory()->create(['repository' => 'suitecrm-client-atelier-martin']);
        Role::query()->where('name', RoleName::Administrator->value)->sole()->removePermission(PermissionName::ViewMonitoring);
        $this->user = $this->user->fresh();

        $this->actingAs($this->user)->get(route('monitoring.index'))->assertForbidden();
        $this->actingAs($this->user)->post(route('monitoring.refresh'))->assertForbidden();
        $this->actingAs($this->user)->get(route('servers.edit', $server))->assertInertia(fn (Assert $page) => $page
            ->where('monitoring', null)
            ->where('auth.can.view_monitoring', false));
        $this->actingAs($this->user)->get(route('clients.show', 'atelier-martin'))->assertInertia(fn (Assert $page) => $page->where('monitoring', null));
    });

    it('is for signed-in people', function (): void {
        $this->get(route('monitoring.index'))->assertRedirect(route('login'));
    });
});
