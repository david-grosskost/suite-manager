<?php

use App\Actions\Clients\Retire\EraseClientTraces;
use App\Actions\Monitoring\RefreshBackups;
use App\Enums\ClientRetirementState;
use App\Enums\ClientStep;
use App\Enums\PermissionName;
use App\Enums\RoleName;
use App\Http\Integrations\Grafana\Requests\ListActiveAlerts;
use App\Http\Integrations\Grafana\Requests\QueryBackups;
use App\Http\Integrations\Grafana\Requests\QueryMeasures;
use App\Models\BackupAttempt;
use App\Models\BackupRepository;
use App\Models\BackupSnapshot;
use App\Models\Client;
use App\Models\ClientMove;
use App\Models\ClientRetirement;
use App\Models\ClientSnapshot;
use App\Models\Role;
use App\Models\Server;
use App\Models\StandbyPlan;
use App\Models\User;
use App\Support\Monitoring\BackupReading;
use Carbon\CarbonInterface;
use Inertia\Testing\AssertableInertia as Assert;
use Saloon\Http\Faking\MockClient;
use Saloon\Http\Faking\MockResponse;

/*
 * The backups and the standby copies, published by the servers with the
 * measures of the monitoring (a MockClient, with the names and the labels of
 * docs/surveillance.md in the server repository) and only shown here.
 */

const HERE = 'vps-hostinger.example.test';
const ELSEWHERE = 'vps-ovh.example.test';

beforeEach(function (): void {
    config(['services.grafana.url' => 'https://grafana.example.test', 'services.grafana.token' => 'glsa_test']);
    $this->travelTo('2026-12-23 09:00:00');
    $this->user = User::factory()->withRole(RoleName::Salesperson)->create();
    $this->server = Server::factory()->create(['name' => 'VPS Hostinger', 'host' => HERE]);
    Server::factory()->create(['name' => 'VPS OVH', 'host' => ELSEWHERE]);
    ClientSnapshot::factory()->create(['repository' => 'suitecrm-client-acme', 'name' => 'Acme', 'deploy_host' => HERE, 'deployed_at' => now()->subDays(40)]);
});

afterEach(fn () => MockClient::destroyGlobal());

/**
 * @param  array<string, string>  $labels
 * @return array<string, mixed>
 */
function published(string $name, int|CarbonInterface $value, array $labels = [], string $server = HERE): array
{
    return [
        'metric' => ['__name__' => "server_{$name}", 'server' => $server, ...$labels],
        'value' => [now()->getTimestamp(), (string) ($value instanceof CarbonInterface ? $value->getTimestamp() : $value)],
    ];
}

/**
 * A backup of a server, one line per production it holds.
 *
 * @param  list<string>  $clients
 * @return list<array<string, mixed>>
 */
function backupOf(array $clients, CarbonInterface $at, string $id = 'aaaaaaaa', string $type = 'nightly', string $server = HERE): array
{
    return array_map(fn (string $client): array => published('backup_timestamp_seconds', $at, ['type' => $type, 'snapshot' => $id, 'client' => $client, 'environment' => 'prod'], $server), $clients);
}

/**
 * A server whose lists were just read, that copies acme every hour.
 *
 * @return list<array<string, mixed>>
 */
function publishing(?CarbonInterface $readAt = null, int $interval = 3600): array
{
    $readAt ??= now()->subMinutes(5);

    return [
        published('backup_read_timestamp_seconds', $readAt),
        published('backup_repository_bytes', 5_368_709_120),
        published('standby_read_timestamp_seconds', $readAt, ['kept_on' => ELSEWHERE]),
        published('standby_interval_seconds', $interval, ['client' => 'acme', 'environment' => 'prod', 'kept_on' => ELSEWHERE]),
    ];
}

/**
 * @return array<string, mixed>
 */
function copyOf(string $client, CarbonInterface $at, string $id = 'cccccccc'): array
{
    return published('standby_timestamp_seconds', $at, ['kept_on' => ELSEWHERE, 'snapshot' => $id, 'client' => $client, 'environment' => 'prod']);
}

/**
 * Reads what the servers publish from now on.
 *
 * @param  list<array<string, mixed>>  $lines
 */
function readBackups(array $lines): ?string
{
    MockClient::destroyGlobal();
    MockClient::global([QueryBackups::class => MockResponse::make(['status' => 'success', 'data' => ['resultType' => 'vector', 'result' => $lines]])]);

    return app(RefreshBackups::class)->handle();
}

/**
 * What the « Sauvegardes » tab of acme shows.
 */
function acmeShows(string $nightly, string $standby): void
{
    test()->actingAs(test()->user)->get(route('clients.show', 'acme'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('backups.nightly.state', $nightly)
            ->where('backups.standby.state', $standby)
            ->etc());
}

describe('the lights of a client', function (): void {
    it('are « à jour », with the dates, the age and the servers', function (): void {
        readBackups([...publishing(), ...backupOf(['acme', 'dupont'], now()->subHours(6)), copyOf('acme', now()->subMinutes(40))]);
        $grafana = MockClient::getGlobal();
        $sent = count($grafana->getRecordedResponses());

        $this->actingAs($this->user)->get(route('clients.show', 'acme'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('backups.nightly.state', 'ok')
                ->where('backups.nightly.label', 'À jour')
                ->where('backups.nightly.taken_at', '2026-12-23T03:00:00+00:00')
                ->where('backups.nightly.age', 'il y a 6 heures')
                ->where('backups.nightly.server', 'VPS Hostinger')
                ->where('backups.standby.state', 'ok')
                ->where('backups.standby.server', 'VPS OVH')
                ->where('backups.copies.0.kept_on', 'VPS OVH')
                ->where('backups.copies.0.snapshot', 'cccccccc'));

        // The page never reads Grafana.
        expect(count($grafana->getRecordedResponses()))->toBe($sent);
    });

    it('are late beyond 26 hours, and twice the interval plus 30 minutes', function (int $nightlyMinutes, int $copyMinutes, int $interval, string $nightly, string $standby): void {
        readBackups([...publishing(interval: $interval), ...backupOf(['acme'], now()->subMinutes($nightlyMinutes)), copyOf('acme', now()->subMinutes($copyMinutes))]);

        acmeShows($nightly, $standby);
    })->with([
        'at the limit' => [26 * 60, 150, 3600, 'ok', 'ok'],
        'just beyond' => [26 * 60 + 1, 151, 3600, 'late', 'late'],
        'copied every 15 minutes' => [60, 61, 900, 'ok', 'late'],
        'copied every 4 hours' => [60, 500, 14400, 'ok', 'ok'],
    ]);

    it('are « absente » without any', function (): void {
        readBackups(publishing());

        acmeShows('missing', 'missing');
    });

    it('do not take a backup before a deployment for a nightly one', function (): void {
        readBackups([...publishing(), ...backupOf(['acme'], now()->subHour(), type: 'pre-deploy')]);

        acmeShows('missing', 'missing');
    });

    it('are grey for a copy turned off, and tell the other reasons', function (string $reason, string $state, string $detail): void {
        readBackups([
            published('backup_read_timestamp_seconds', now()),
            ...backupOf(['acme'], now()->subHours(6)),
            published('standby_disabled', 1, ['client' => 'acme', 'environment' => 'prod', 'reason' => $reason]),
        ]);

        $this->actingAs($this->user)->get(route('clients.show', 'acme'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('backups.standby.state', $state)
                ->where('backups.standby.detail', $detail));

        // Not a problem: the list shows the nightly backup's light.
        $this->actingAs($this->user)->get(route('monitoring.index'))
            ->assertInertia(fn (Assert $page) => $page->where('sites.0.backup.state', $state === 'disabled' ? 'ok' : $state));
    })->with([
        ['off', 'disabled', 'Pas de copie, réglage du client.'],
        ['stopped', 'disabled', 'La prod est arrêtée : pas de nouvelle copie.'],
        ['no-host', 'missing', 'Aucun serveur de secours n’est réglé pour cette prod.'],
        ['something-new', 'missing', 'Cette prod n’est pas copiée.'],
    ]);

    it('announce the first backup of a new production for 26 hours', function (int $hours, string $nightly): void {
        Client::factory()->create(['repository' => 'suitecrm-client-acme', 'slug' => 'acme', 'step' => ClientStep::Done, 'promoted_at' => now()->subHours($hours)]);
        readBackups([...publishing(), copyOf('acme', now()->subMinutes(10))]);

        acmeShows($nightly, 'ok');
    })->with([[2, 'pending'], [26, 'pending'], [27, 'missing']]);

    it('says it in words', function (): void {
        ClientSnapshot::query()->update(['deployed_at' => now()->subMinutes(20)]);
        readBackups(publishing());

        $this->actingAs($this->user)->get(route('clients.show', 'acme'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('backups.nightly.detail', 'Première sauvegarde cette nuit.')
                ->where('backups.standby.state', 'pending'));
    });

    it('do not take a new deployment for a new production', function (): void {
        ClientSnapshot::query()->update(['deployed_at' => now()->subHour()]);
        readBackups([...publishing(), ...backupOf(['acme'], now()->subDays(3), type: 'pre-deploy')]);

        acmeShows('missing', 'missing');
    });

    it('tell a failed attempt', function (): void {
        readBackups([
            ...publishing(), ...backupOf(['acme'], now()->subHours(30)),
            published('backup_attempt_timestamp_seconds', now()->subHours(6), ['type' => 'nightly']),
            published('backup_attempt_success', 0, ['type' => 'nightly']),
        ]);

        $this->actingAs($this->user)->get(route('clients.show', 'acme'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('backups.nightly.state', 'late')
                ->where('backups.nightly.detail', 'La dernière tentative a échoué.'));
    });
});

describe('« inconnu »', function (): void {
    it('is said when nothing recent is known, whatever was recorded', function (Closure $happens): void {
        $lines = [...publishing(), ...backupOf(['acme'], now()->subHours(6)), copyOf('acme', now()->subMinutes(10))];
        readBackups($lines);
        $happens();

        acmeShows('unknown', 'unknown');
        $this->actingAs($this->user)->get(route('monitoring.index'))
            ->assertInertia(fn (Assert $page) => $page->where('sites.0.backup.state', 'unknown'));

        // The dates stay, as the last known.
        expect(BackupSnapshot::query()->count())->toBe(2);
    })->with([
        'Grafana silent' => [function (): void {
            MockClient::destroyGlobal();
            MockClient::global([MockResponse::make('', 503)]);
            expect(app(RefreshBackups::class)->handle())->toBe('Grafana a répondu par une erreur (503).');
        }],
        'not read for a while' => [fn () => test()->travel(BackupReading::FRESH_MINUTES + 1)->minutes()],
        'not configured' => [fn () => config(['services.grafana.token' => null])],
        'the server went silent' => [fn () => readBackups([published('backup_read_timestamp_seconds', now(), server: ELSEWHERE)])],
    ]);

    it('is said when the server read its lists too long ago', function (): void {
        readBackups([...publishing(now()->subHours(27)), ...backupOf(['acme'], now()->subHours(6)), copyOf('acme', now()->subMinutes(10))]);

        acmeShows('unknown', 'unknown');
    });

    it('is said rather than « en retard » when a backup succeeded since the list was read', function (): void {
        readBackups([
            ...publishing(now()->subHours(8)), ...backupOf(['acme'], now()->subHours(30)),
            published('backup_attempt_timestamp_seconds', now()->subHours(6), ['type' => 'nightly']),
            published('backup_attempt_success', 1, ['type' => 'nightly']),
        ]);

        acmeShows('unknown', 'missing');
    });

    it('is said for a server that publishes nothing', function (): void {
        readBackups([]);

        acmeShows('unknown', 'unknown');
    });
});

describe('the dates', function (): void {
    it('are listed from the latest, with their type in French', function (): void {
        readBackups([
            ...publishing(),
            ...backupOf(['acme', 'dupont'], now()->subDays(2), 'aaaaaaa1'),
            ...backupOf(['acme'], now()->subHours(6), 'aaaaaaa2'),
            ...backupOf(['acme'], now()->subDay(), 'aaaaaaa3', 'pre-deploy'),
            ...backupOf(['dupont'], now()->subHour(), 'aaaaaaa4', 'pre-move'),
            ...backupOf(['acme'], now()->subDays(5), 'aaaaaaa5', 'by-hand'),
        ]);

        $this->actingAs($this->user)->get(route('clients.show', 'acme'))
            ->assertInertia(fn (Assert $page) => $page
                ->has('backups.backups', 4)
                ->where('backups.backups.0.snapshot', 'aaaaaaa2')
                ->where('backups.backups.0.type_label', 'Nuit')
                ->where('backups.backups.1.type_label', 'Avant déploiement')
                ->where('backups.backups.2.snapshot', 'aaaaaaa1')
                ->where('backups.backups.3.type_label', 'by-hand')
                ->has('backups.copies', 0));
    });

    it('of a client that moved are on both servers, its lights on the new one', function (): void {
        ClientMove::factory()->done()->create(['repository' => 'suitecrm-client-acme', 'production_server_id' => $this->server->id, 'production_moved_at' => now()->subHours(3)]);
        readBackups([
            ...publishing(),
            published('backup_read_timestamp_seconds', now(), server: ELSEWHERE),
            ...backupOf(['acme'], now()->subHours(6), 'bbbbbbbb', server: ELSEWHERE),
            ...backupOf(['acme'], now()->subHours(3), 'aaaaaaaa', 'post-move'),
            copyOf('acme', now()->subMinutes(10)),
        ]);

        acmeShows('pending', 'ok');
        $this->actingAs($this->user)->get(route('clients.show', 'acme'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('backups.backups.0.server', 'VPS Hostinger')
                ->where('backups.backups.0.type_label', 'Après déménagement')
                ->where('backups.backups.1.server', 'VPS OVH'));

        // The night after without one: the old server's does not count.
        $this->travel(24)->hours();
        readBackups([...publishing(), published('backup_read_timestamp_seconds', now(), server: ELSEWHERE), ...backupOf(['acme'], now()->subHours(6), server: ELSEWHERE)]);
        acmeShows('missing', 'missing');
    });
});

describe('the other pages', function (): void {
    it('show the more serious light in the list of clients, and a client the suite-manager does not know', function (): void {
        MockClient::global([
            QueryMeasures::class => MockResponse::make(['status' => 'success', 'data' => ['result' => [
                ['metric' => ['__name__' => 'monitoring:site_up', 'server' => HERE, 'client' => 'dupont', 'environment' => 'prod', 'site' => 'dupont.example.test'], 'value' => [1, '1']],
                ['metric' => ['__name__' => 'monitoring:site_up', 'server' => HERE, 'site' => 'other.example.test'], 'value' => [1, '1']],
            ]]]),
            ListActiveAlerts::class => MockResponse::make([]),
            QueryBackups::class => MockResponse::make(['status' => 'success', 'data' => ['result' => [
                ...publishing(), ...backupOf(['acme', 'dupont'], now()->subHours(6)), copyOf('acme', now()->subHours(5)),
                published('standby_disabled', 1, ['client' => 'dupont', 'environment' => 'prod', 'reason' => 'off']),
            ]]]),
        ]);

        // « Actualiser » reads the backups too.
        $this->actingAs($this->user)->post(route('monitoring.refresh'))->assertInertiaFlash('success', 'La surveillance est à jour.');

        $this->actingAs($this->user)->get(route('monitoring.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('sites.0.name', 'Acme')
                ->where('sites.0.backup', ['state' => 'late', 'label' => 'En retard'])
                ->where('sites.1.name', 'dupont')
                ->where('sites.1.backup.state', 'ok')
                ->where('sites.2.backup', null));
    });

    it('show the runs, the size and the productions of a server', function (): void {
        readBackups([
            ...publishing(), ...backupOf(['acme', 'dupont'], now()->subHours(6)), ...backupOf(['gone'], now()->subDays(9), 'aaaaaaa9'),
            copyOf('acme', now()->subMinutes(10)),
            published('standby_repository_bytes', 1_073_741_824, ['kept_on' => ELSEWHERE]),
            published('backup_attempt_timestamp_seconds', now()->subHours(6), ['type' => 'nightly']),
            published('backup_attempt_success', 1, ['type' => 'nightly']),
            published('backup_attempt_timestamp_seconds', now()->subHour(), ['type' => 'pre-deploy']),
            published('backup_attempt_success', 0, ['type' => 'pre-deploy']),
        ]);

        $this->actingAs($this->user)->get(route('servers.edit', $this->server))
            ->assertInertia(fn (Assert $page) => $page
                ->where('backups.known', true)
                ->where('backups.last_run.type_label', 'Avant déploiement')
                ->where('backups.last_run.succeeded', false)
                ->where('backups.size_bytes', 5_368_709_120)
                ->where('backups.standby_sizes', [['server' => 'VPS OVH', 'size_bytes' => 1_073_741_824]])
                ->has('backups.productions', 2)
                ->where('backups.productions.0.name', 'Acme')
                ->where('backups.productions.0.known', true)
                ->where('backups.productions.0.standby.server', 'VPS OVH')
                ->where('backups.productions.1.name', 'dupont')
                ->where('backups.productions.1.known', false)
                ->where('backups.productions.1.nightly.state', 'ok'));
    });

    it('need the monitoring.view permission', function (): void {
        Role::query()->where('name', RoleName::Salesperson->value)->sole()->removePermission(PermissionName::ViewMonitoring);
        $user = $this->user->fresh();

        $this->actingAs($user)->get(route('clients.show', 'acme'))->assertInertia(fn (Assert $page) => $page->where('backups', null));
        $this->actingAs($user)->get(route('servers.edit', $this->server))->assertInertia(fn (Assert $page) => $page->where('backups', null));
    });
});

describe('the reading', function (): void {
    it('is made every five minutes by the task of every minute, again at once after a failure', function (): void {
        $count = function (int $status = 200): int {
            MockClient::destroyGlobal();
            $grafana = MockClient::global([
                QueryMeasures::class => MockResponse::make(['status' => 'success', 'data' => ['result' => []]]),
                ListActiveAlerts::class => MockResponse::make([]),
                QueryBackups::class => MockResponse::make(['status' => 'success', 'data' => ['result' => []]], $status),
            ]);
            $this->artisan('monitoring:refresh');

            return count(array_filter($grafana->getRecordedResponses(), fn ($response): bool => $response->getRequest() instanceof QueryBackups));
        };

        expect($count())->toBe(1);
        $this->travel(4)->minutes();
        expect($count())->toBe(0);
        $this->travel(1)->minutes();
        expect($count(503))->toBe(1);
        $this->travel(1)->minutes();
        expect($count())->toBe(1);
    });

    it('replaces what a server said, and forgets one silent for a month', function (): void {
        readBackups([...publishing(), ...backupOf(['acme'], now()->subDays(1), 'aaaaaaa1')]);
        readBackups([...publishing(), ...backupOf(['acme'], now()->subHours(6), 'aaaaaaa2')]);
        expect(BackupSnapshot::query()->pluck('snapshot')->all())->toBe(['aaaaaaa2']);

        $other = [published('backup_read_timestamp_seconds', now(), server: ELSEWHERE)];
        $this->travel(29)->days();
        readBackups($other);
        expect(BackupSnapshot::query()->count())->toBe(1);

        $this->travel(2)->days();
        readBackups($other);
        expect(BackupSnapshot::query()->count())->toBe(0)
            ->and(BackupRepository::query()->pluck('server')->all())->toBe([ELSEWHERE]);
    });

    it('forgets a client that was retired, even while a server still has its backups', function (): void {
        $lines = [
            ...publishing(), ...backupOf(['acme', 'dupont'], now()->subHours(6)), copyOf('acme', now()->subMinutes(10)),
            published('standby_attempt_timestamp_seconds', now(), ['client' => 'acme', 'environment' => 'prod']),
            published('standby_attempt_success', 1, ['client' => 'acme', 'environment' => 'prod']),
        ];
        readBackups($lines);
        expect(BackupAttempt::query()->count())->toBe(1);

        $retirement = ClientRetirement::factory()->create(['repository' => 'suitecrm-client-acme', 'slug' => 'acme', 'state' => ClientRetirementState::Done]);
        app(EraseClientTraces::class)->handle($retirement);

        $left = fn (): array => [BackupSnapshot::query()->pluck('client')->all(), BackupAttempt::query()->count(), StandbyPlan::query()->count()];
        expect($left())->toBe([['dupont'], 0, 0]);
        readBackups($lines);
        expect($left())->toBe([['dupont'], 0, 0]);
    });
});
