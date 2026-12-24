<?php

use App\Enums\BackupKind;
use App\Enums\RoleName;
use App\Models\BackupRepository;
use App\Models\BackupSnapshot;
use App\Models\ClientSnapshot;
use App\Models\MonitoredServer;
use App\Models\Server;
use App\Models\StandbyPlan;
use App\Models\User;
use App\Support\Clients\ClientRefresh;
use App\Support\Monitoring\BackupReading;
use App\Support\Monitoring\MonitoringReading;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;
use Saloon\Http\Faking\MockClient;

/*
 * Hébergement › Configuration: the standby server chosen for each server,
 * against the one it really uses, as published with its measures. Only the
 * database is read: the empty MockClient refuses any request.
 */

beforeEach(function (): void {
    MockClient::global([]);
    config(['services.grafana.url' => 'https://grafana.example.test', 'services.grafana.token' => 'glsa_test']);
    app(BackupReading::class)->succeeded();
    app(MonitoringReading::class)->succeeded();
    $this->alpha = productionServer('Alpha');
    $this->bravo = productionServer('Bravo');
    $this->actingAs(User::factory()->administrator()->create());
});

afterEach(fn () => MockClient::destroyGlobal());

function productionServer(string $name): Server
{
    return Server::factory()->create(['name' => $name, 'host' => 'vps-'.strtolower($name).'.example.test', 'hosts_production' => true]);
}

/**
 * The server publishes its backups; and copies these productions, if any.
 *
 * @param  array<string, Server|string>  $productions  slug => its standby server, or why there is none
 */
function publishes(Server $server, array $productions = [], bool $copied = true): void
{
    BackupRepository::query()->create(['kind' => BackupKind::Backup, 'server' => $server->host, 'kept_on' => null, 'current' => true, 'read_at' => now()]);

    foreach ($productions as $slug => $standby) {
        $keptOn = $standby instanceof Server ? $standby->host : null;
        StandbyPlan::query()->create([
            'server' => $server->host, 'client' => $slug, 'kept_on' => $keptOn,
            'interval_seconds' => $keptOn === null ? null : 3600, 'disabled_reason' => $keptOn === null ? $standby : null,
        ]);

        if ($keptOn !== null && $copied) {
            BackupSnapshot::query()->create(['kind' => BackupKind::Standby, 'server' => $server->host, 'kept_on' => $keptOn, 'snapshot' => 'aaaaaaaa', 'client' => $slug, 'taken_at' => now()]);
        }
    }
}

function choose(Server $server, ?Server $standby): TestResponse
{
    return test()->put(route('hosting.standby', $server), ['standby_server_id' => $standby?->id]);
}

/**
 * The line of a server, Alpha by default.
 *
 * @return array<string, mixed>
 */
function linkOf(string $name = 'Alpha'): array
{
    /** @var array<string, mixed> */
    return collect(test()->get(route('hosting.configuration'))->assertOk()->inertiaProps('links'))->firstWhere('server.name', $name);
}

describe('the state of a link', function (): void {
    it('is « en place » when the server copies where it was chosen', function (): void {
        choose($this->alpha, $this->bravo);
        publishes($this->alpha, ['acme' => $this->bravo]);

        expect(linkOf())->toMatchArray(['state' => 'in-place', 'label' => 'En place', 'used' => 'Bravo', 'unprotected' => false, 'steps' => []]);
    });

    it('is « à faire » when the server copies elsewhere, or nothing yet', function (): void {
        $charlie = productionServer('Charlie');
        choose($this->alpha, $this->bravo);
        publishes($this->alpha, ['acme' => $charlie]);
        expect(linkOf())->toMatchArray(['state' => 'to-do', 'used' => 'Charlie', 'used_detail' => null]);

        StandbyPlan::query()->delete();
        BackupSnapshot::query()->delete();
        expect(linkOf())->toMatchArray(['state' => 'to-do', 'used' => null]);

        publishes($this->alpha, ['acme' => $this->bravo], copied: false);
        expect(linkOf())->toMatchArray(['state' => 'to-do', 'used' => 'Bravo', 'used_detail' => 'Aucune copie n’y est encore.']);

        StandbyPlan::query()->delete();
        publishes($this->alpha, ['acme' => 'no-host']);
        expect(linkOf())->toMatchArray(['state' => 'to-do', 'used' => null, 'used_detail' => 'Aucun serveur de secours n’est réglé pour cette prod.']);
    });

    it('is « aucun secours », a warning, when none is chosen nor used', function (): void {
        publishes($this->alpha, ['acme' => 'no-host']);

        expect(linkOf())->toMatchArray(['state' => 'none', 'chosen' => null, 'used' => null, 'unprotected' => true, 'steps' => []]);
    });

    it('asks to choose here the server already used, without any command to run', function (): void {
        publishes($this->alpha, ['acme' => $this->bravo]);

        expect(linkOf())->toMatchArray(['state' => 'to-do', 'chosen' => null, 'used' => 'Bravo', 'unprotected' => false, 'steps' => []]);
    });

    it('is « inconnu » without the monitoring, or once it is silent, and the choice still works', function (Closure $silence): void {
        publishes($this->alpha, ['acme' => $this->bravo]);
        $silence();

        choose($this->alpha, $this->bravo)->assertRedirect(route('hosting.configuration'));

        expect($link = linkOf())->toMatchArray(['state' => 'unknown', 'used' => null, 'unprotected' => false])
            ->and($link['chosen']['name'])->toBe('Bravo')
            ->and($link['steps'])->toHaveCount(4)
            ->and(linkOf('Bravo'))->toMatchArray(['state' => 'unknown', 'unprotected' => true]);
    })->with([
        'not configured' => [fn () => config(['services.grafana.url' => null, 'services.grafana.token' => null])],
        'silent for an hour' => [fn () => test()->travel(1)->hours()],
        'nothing published by this server' => [fn () => BackupRepository::query()->delete()],
    ]);

    it('takes two servers that are the standby of each other', function (): void {
        choose($this->alpha, $this->bravo)->assertSessionHasNoErrors();
        choose($this->bravo, $this->alpha)->assertSessionHasNoErrors();
        publishes($this->alpha, ['acme' => $this->bravo]);
        publishes($this->bravo, ['beta' => $this->alpha]);

        expect(linkOf()['state'])->toBe('in-place')->and(linkOf('Bravo')['state'])->toBe('in-place');
    });
});

it('has a line per server that hosts productions, or for which a standby was chosen', function (): void {
    Server::factory()->create(['name' => 'Demos']);
    $former = Server::factory()->create(['name' => 'Former', 'host' => 'vps-former.example.test']);
    Server::factory()->create(['name' => 'Linked', 'standby_server_id' => $this->alpha->id]);
    ClientSnapshot::factory()->create(['repository' => 'suitecrm-client-acme', 'deploy_host' => $former->host]);

    $this->get(route('hosting.configuration'))->assertInertia(fn (Assert $page) => $page
        ->component('Hosting/Configuration')
        ->where('links.0.server.name', 'Alpha')
        ->where('links.1.server.name', 'Bravo')
        ->where('links.2.server.name', 'Former')
        ->where('links.2.productions', 1)
        ->where('links.3.server.name', 'Linked')
        ->has('links', 4)
        ->has('servers', 5));
});

describe('the steps to follow', function (): void {
    it('are the commands of docs/secours.md, with the right server for each', function (): void {
        choose($this->alpha, $this->bravo);
        publishes($this->alpha, ['acme' => 'no-host']);

        $link = linkOf();

        expect($link['sender'])->toBe('vps-alpha')
            ->and($link['steps'])->toBe([
                ['key' => 'prepare', 'server' => 'Alpha', 'setting' => 'STANDBY_HOST=vps-bravo.example.test', 'commands' => ['cd /srv/server && make standby@init']],
                ['key' => 'authorize', 'server' => 'Bravo', 'setting' => null, 'commands' => ['cd /srv/server && make standby@authorize FROM=vps-alpha']],
                ['key' => 'copy', 'server' => 'Alpha', 'setting' => null, 'commands' => ['cd /srv/server && make standby@init', 'cd /srv/server && make standby@run', 'cd /srv/server && make standby@schedule']],
                ['key' => 'alert', 'server' => 'Alpha', 'setting' => null, 'commands' => ['cd /srv/server && make standby@alert']],
            ]);
    });

    it('name a server known by its IP address after its name', function (): void {
        $this->alpha->update(['name' => 'VPS Été', 'host' => '203.0.113.7']);
        choose($this->alpha, $this->bravo);

        expect(linkOf('VPS Été')['sender'])->toBe('vps-ete');
    });
});

it('lists the clients copied elsewhere than on the standby server of their server', function (): void {
    $charlie = productionServer('Charlie');
    ClientSnapshot::factory()->create(['repository' => 'suitecrm-client-beta', 'name' => 'Beta Conseil', 'deploy_host' => $this->alpha->host]);
    choose($this->alpha, $this->bravo);
    publishes($this->alpha, ['acme' => $this->bravo, 'beta' => $charlie, 'gone' => $charlie, 'quiet' => 'off']);

    expect(linkOf())->toMatchArray(['state' => 'in-place', 'exceptions' => [
        ['slug' => 'beta', 'name' => 'Beta Conseil', 'known' => true, 'kept_on' => 'Charlie'],
        ['slug' => 'gone', 'name' => 'gone', 'known' => false, 'kept_on' => 'Charlie'],
    ]]);
});

describe('the choice', function (): void {
    it('is recorded, and says that nothing changed on the servers', function (): void {
        choose($this->alpha, $this->bravo)
            ->assertRedirect(route('hosting.configuration'))
            ->assertInertiaFlash('success', 'Bravo est choisi comme secours de Alpha. Rien n’a changé sur les serveurs.');
        expect($this->alpha->refresh()->standby_server_id)->toBe($this->bravo->id);

        choose($this->alpha, null)->assertSessionHasNoErrors();
        expect($this->alpha->refresh()->standby_server_id)->toBeNull();
    });

    it('refuses the server itself, an unknown one, and a request without any', function (): void {
        choose($this->alpha, $this->alpha)->assertSessionHasErrors(['standby_server_id' => 'Un serveur ne peut pas être son propre serveur de secours.']);
        $this->put(route('hosting.standby', $this->alpha), ['standby_server_id' => 999])->assertSessionHasErrors('standby_server_id');
        $this->put(route('hosting.standby', $this->alpha), [])->assertSessionHasErrors('standby_server_id');

        expect($this->alpha->refresh()->standby_server_id)->toBeNull();
    });
});

describe('deleting a standby server', function (): void {
    beforeEach(fn () => app(ClientRefresh::class)->finished());

    it('is refused while another server counts on it, with the reason', function (Closure $counts): void {
        $counts();

        $this->deleteJson(route('servers.destroy', $this->bravo))->assertOk()->assertExactJson([
            'deleted' => false,
            'message' => 'Suppression impossible : Bravo est le serveur de secours de Alpha. Choisissez d’abord un autre secours dans Hébergement › Configuration.',
        ]);
        expect($this->bravo->fresh())->not->toBeNull();
    })->with([
        'chosen here' => [fn () => test()->alpha->update(['standby_server_id' => test()->bravo->id])],
        'used by the server' => [fn () => publishes(test()->alpha, ['acme' => test()->bravo])],
    ]);

    it('is possible once nothing counts on it, even if it has a standby server itself', function (): void {
        $this->bravo->update(['standby_server_id' => $this->alpha->id]);

        $this->deleteJson(route('servers.destroy', $this->bravo))->assertJson(['deleted' => true]);
    });
});

describe('the monitoring', function (): void {
    it('shows Grafana\'s address and which servers send measures', function (): void {
        MonitoredServer::query()->create(['host' => $this->alpha->host, 'up' => true, 'cpu' => 0.1]);

        $this->get(route('hosting.configuration'))->assertInertia(fn (Assert $page) => $page
            ->where('monitoring.configured', true)
            ->where('monitoring.current', true)
            ->where('monitoring.grafana_url', 'https://grafana.example.test')
            ->where('monitoring.servers', [['name' => 'Alpha', 'measures' => 'sends'], ['name' => 'Bravo', 'measures' => 'silent']]));

        $this->travel(1)->hours();
        $this->get(route('hosting.configuration'))->assertInertia(fn (Assert $page) => $page
            ->where('monitoring.current', false)
            ->where('monitoring.servers.0.measures', 'unknown'));
    });
});

it('is refused to the three other roles', function (RoleName $role): void {
    $this->actingAs(User::factory()->withRole($role)->create());

    $this->get(route('hosting.configuration'))->assertForbidden();
    choose($this->alpha, $this->bravo)->assertForbidden();

    expect($this->alpha->refresh()->standby_server_id)->toBeNull();
})->with([RoleName::Support, RoleName::Salesperson, RoleName::Consultant]);
