<?php

use App\Enums\ClientAction;
use App\Enums\ClientRunStatus;
use App\Enums\PermissionName;
use App\Enums\RoleName;
use App\Enums\StandbySetting;
use App\Http\Integrations\GitHub\Auth\GitHubCredentials;
use App\Http\Integrations\GitHub\Requests\DispatchWorkflow;
use App\Http\Integrations\GitHub\Requests\GetEnvironmentVariable;
use App\Http\Integrations\GitHub\Requests\ListEnvironmentVariables;
use App\Http\Integrations\GitHub\Requests\SaveEnvironmentVariable;
use App\Models\BackupRepository;
use App\Models\ClientMove;
use App\Models\ClientRetirement;
use App\Models\ClientRun;
use App\Models\ClientSnapshot;
use App\Models\Role;
use App\Models\Server;
use App\Models\StandbyPlan;
use App\Models\User;
use App\Support\Monitoring\BackupReading;
use Illuminate\Support\Facades\Queue;
use Inertia\Testing\AssertableInertia as Assert;
use Saloon\Http\Faking\MockClient;
use Saloon\Http\Faking\MockResponse;
use Tests\Fakes\FakeGitHubCredentials;

/*
 * « Réglage de la copie de secours »: STANDBY_SETTING in GitHub (a MockClient),
 * beside what the server says it does (standby_plans). Nothing is deployed.
 */

const STANDBY_HOME = 'vps-hostinger.example.test';

beforeEach(function (): void {
    Queue::fake();
    $this->travelTo('2026-12-23 09:00:00');
    $this->app->instance(GitHubCredentials::class, new FakeGitHubCredentials);
    config(['services.grafana.url' => 'https://grafana.example.test', 'services.grafana.token' => 'glsa_test']);
    $this->user = User::factory()->withRole(RoleName::Salesperson)->create();
    Server::factory()->create(['name' => 'VPS Hostinger', 'host' => STANDBY_HOME]);
    ClientSnapshot::factory()->create(['repository' => 'suitecrm-client-acme', 'name' => 'Acme', 'deploy_host' => STANDBY_HOME, 'deployed_at' => now()->subDay()]);
});

afterEach(fn () => MockClient::destroyGlobal());

/**
 * GitHub with this STANDBY_SETTING (null: absent), last changed then.
 */
function gitHubHolds(?string $value, string $updatedAt = '2026-12-20T09:00:00Z'): MockClient
{
    MockClient::destroyGlobal();
    $variables = [['name' => 'APP_SLUG', 'value' => 'acme', 'updated_at' => '2026-12-01T09:00:00Z']];

    if ($value !== null) {
        $variables[] = ['name' => 'STANDBY_SETTING', 'value' => $value, 'updated_at' => $updatedAt];
    }

    return MockClient::global([
        ListEnvironmentVariables::class => MockResponse::make(['total_count' => count($variables), 'variables' => $variables]),
        GetEnvironmentVariable::class => $value === null ? MockResponse::make(['message' => 'Not Found'], 404) : MockResponse::make(['name' => 'STANDBY_SETTING', 'value' => $value]),
        SaveEnvironmentVariable::class => MockResponse::make('', 204),
    ]);
}

/**
 * The server says it copies acme every so many minutes, or why it does not.
 */
function serverDoes(?int $minutes, ?string $reason = null): void
{
    app(BackupReading::class)->succeeded();
    BackupRepository::query()->create(['kind' => 'backup', 'server' => STANDBY_HOME, 'read_at' => now(), 'current' => true]);
    StandbyPlan::query()->create(['server' => STANDBY_HOME, 'client' => 'acme', 'kept_on' => $minutes === null ? null : 'vps-ovh.example.test', 'interval_seconds' => $minutes === null ? null : $minutes * 60, 'disabled_reason' => $reason]);
}

/**
 * What the card shows, once read from GitHub.
 *
 * @param  array<string, mixed>  $expected
 */
function standbyCard(array $expected): void
{
    test()->actingAs(test()->user)->get(route('clients.show', 'acme'))->assertOk()
        ->assertInertia(fn (Assert $page) => $page->missing('standby')->loadDeferredProps('standby', function (Assert $reload) use ($expected): void {
            foreach ($expected as $key => $value) {
                $reload->where("standby.{$key}", $value);
            }
        }));
}

describe('saving', function (): void {
    it('writes each value, and deploys nothing', function (StandbySetting $setting): void {
        $gitHub = gitHubHolds(null);

        $this->actingAs($this->user)->put(route('clients.standby.update', 'acme'), ['setting' => $setting->value])
            ->assertRedirect(route('clients.show', 'acme'))->assertInertiaFlash('success');

        $gitHub->assertSent(fn ($request): bool => $request instanceof SaveEnvironmentVariable
            && str_ends_with($request->resolveEndpoint(), '/suitecrm-client-acme/environments/production/variables')
            && $request->body()->all() === ['name' => 'STANDBY_SETTING', 'value' => $setting->value]);
        $gitHub->assertNotSent(DispatchWorkflow::class);
        expect(ClientRun::query()->count())->toBe(0);
    })->with(StandbySetting::cases());

    it('goes back to the setting of the server by writing default, never by removing', function (): void {
        $gitHub = gitHubHolds('15');

        $this->actingAs($this->user)->put(route('clients.standby.update', 'acme'), ['setting' => 'default'])->assertInertiaFlash('success');

        $gitHub->assertSent(fn ($request): bool => $request instanceof SaveEnvironmentVariable
            && str_ends_with($request->resolveEndpoint(), '/variables/STANDBY_SETTING')
            && $request->body()->get('value') === 'default');
        $gitHub->assertSentCount(2);
    });

    it('refuses any other value', function (mixed $value): void {
        $gitHub = gitHubHolds(null);

        $this->actingAs($this->user)->put(route('clients.standby.update', 'acme'), ['setting' => $value])->assertSessionHasErrors('setting');
        $gitHub->assertNothingSent();
    })->with(['20', '', 'on', "15\nSTANDBY_HOST=x", [['15']]]);

    it('is refused while something is at work on the client', function (Closure $work): void {
        $gitHub = gitHubHolds(null);
        $work();

        $this->actingAs($this->user)->put(route('clients.standby.update', 'acme'), ['setting' => '15'])
            ->assertSessionHasErrors(['setting' => __('clients.standby.errors.busy')]);
        $gitHub->assertNothingSent();
    })->with([
        'a move' => [fn () => ClientMove::factory()->create()],
        'a retirement' => [fn () => ClientRetirement::factory()->create(['repository' => 'suitecrm-client-acme', 'slug' => 'acme'])],
        'a deployment' => [fn () => ClientRun::query()->create(['repository' => 'suitecrm-client-acme', 'action' => ClientAction::Deploy, 'environment' => 'production', 'ref' => 'v1.0.0', 'inputs' => [], 'user_id' => test()->user->id, 'status' => ClientRunStatus::Queued])],
    ]);

    it('says it when the environment does not exist, or GitHub does not answer', function (int $status, string $message): void {
        MockClient::global([
            GetEnvironmentVariable::class => MockResponse::make(['message' => 'Not Found'], $status),
            SaveEnvironmentVariable::class => MockResponse::make(['message' => 'Not Found'], $status),
        ]);

        $this->actingAs($this->user)->from(route('clients.standby.edit', 'acme'))->put(route('clients.standby.update', 'acme'), ['setting' => '15'])
            ->assertRedirect(route('clients.standby.edit', 'acme'))
            ->assertInertiaFlash('error', $message);
    })->with([
        [404, fn () => __('clients.standby.no_environment')],
        [403, fn () => __('clients.standby.flash.failed', ['reason' => __('repositories.errors.github', ['status' => 403, 'message' => 'Not Found'])])],
    ]);
});

describe('the form', function (): void {
    it('shows what is chosen', function (?string $value, string $shown, bool $known): void {
        gitHubHolds($value);

        $this->actingAs($this->user)->get(route('clients.standby.edit', 'acme'))
            ->assertInertia(fn (Assert $page) => $page->component('Clients/Standby')
                ->where('client.name', 'Acme')
                ->where('settings.value', $shown)
                ->where('settings.known', $known)
                ->where('settings.environment_exists', true)
                ->has('options', 9)
                ->where('options.1', ['value' => '15', 'label' => 'Tous les quarts d’heure'])
                ->where('loadError', null));
    })->with([[null, 'default', true], ['', 'default', true], ['60', '60', true], ['20', '20', false]]);

    it('opens without an environment, and when GitHub does not answer', function (int $status, bool $exists, bool $failed): void {
        MockClient::global([ListEnvironmentVariables::class => MockResponse::make(['message' => 'No'], $status)]);

        $this->actingAs($this->user)->get(route('clients.standby.edit', 'acme'))->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('settings.environment_exists', $exists)
                ->where('loadError', fn (?string $error): bool => ($error !== null) === $failed));
    })->with([[404, false, false], [403, true, true]]);
});

describe('the card', function (): void {
    it('compares what is chosen with what the server does', function (?string $value, string $updatedAt, ?int $minutes, ?string $reason, string $change): void {
        gitHubHolds($value, $updatedAt);
        serverDoes($minutes, $reason);

        standbyCard(['error' => null, 'items.change' => $change]);
    })->with(function (): array {
        [$before, $since] = ['2026-12-20T09:00:00Z', '2026-12-23T08:00:00Z'];

        return [
            'waits for a deployment' => ['15', $since, 60, null, 'pending'],
            'off, waits for a deployment' => ['off', $since, 60, null, 'pending'],
            'back to the server, waits' => ['default', $since, 15, null, 'pending'],
            'applied' => ['15', $before, 15, null, 'none'],
            'off, applied' => ['off', $before, null, 'off', 'none'],
            'already what the server does' => ['60', $since, 60, null, 'none'],
            'not applied by the deployment' => ['15', $before, 60, null, 'different'],
            'off, still copied' => ['off', $before, 60, null, 'different'],
            'chosen, but off on the server' => ['15', $before, null, 'off', 'different'],
            'no standby server' => ['15', $before, null, 'no-host', 'blocked'],
            'stopped' => ['15', $before, null, 'stopped', 'none'],
            'the server decides' => ['default', $before, 60, null, 'none'],
            'never chosen' => [null, $before, 60, null, 'none'],
        ];
    });

    it('does not conclude just after a deployment', function (): void {
        ClientSnapshot::query()->update(['deployed_at' => now()->subMinutes(5)]);
        gitHubHolds('15');
        serverDoes(60);
        standbyCard(['items.change' => 'checking']);
    });

    it('relies on the date alone when the monitoring is silent', function (Closure $silent): void {
        serverDoes(60);
        $silent();

        gitHubHolds('15', '2026-12-20T09:00:00Z');
        standbyCard(['items.change' => 'none']);
        gitHubHolds('15', '2026-12-23T08:00:00Z');
        standbyCard(['items.change' => 'pending']);

        $this->actingAs($this->user)->get(route('clients.show', 'acme'))
            ->assertInertia(fn (Assert $page) => $page->where('backups.standby_applied', ['label' => 'Inconnu', 'reason' => null]));
    })->with([
        'not read for a while' => [fn () => app(BackupReading::class)->failed('Grafana ne répond pas.')],
        'not configured' => [fn () => config(['services.grafana.token' => null])],
        'the server is silent' => [fn () => BackupRepository::query()->update(['current' => false])],
    ]);

    it('says what the server does', function (?int $minutes, ?string $reason, string $label, ?string $detail): void {
        gitHubHolds(null);
        serverDoes($minutes, $reason);

        $this->actingAs($this->user)->get(route('clients.show', 'acme'))
            ->assertInertia(fn (Assert $page) => $page->where('backups.standby_applied', ['label' => $label, 'reason' => $detail]));
    })->with([
        [15, null, 'Tous les quarts d’heure', null],
        [45, null, 'Toutes les 45 minutes', null],
        [null, 'off', 'Pas de copie', null],
        [null, 'no-host', 'Pas de copie', 'Aucun serveur de secours n’est réglé pour cette prod.'],
    ]);

    it('shows a value it does not know as it is', function (): void {
        gitHubHolds('every-day');
        serverDoes(60);
        standbyCard(['items.label' => 'every-day', 'items.known' => false, 'items.change' => 'none']);
    });

    it('shows a client never deployed, with or without its environment', function (): void {
        ClientSnapshot::query()->update(['deployed_at' => null, 'deployed_version' => null]);

        gitHubHolds('15');
        standbyCard(['items.label' => 'Tous les quarts d’heure', 'items.change' => 'pending', 'items.environment_exists' => true]);

        MockClient::destroyGlobal();
        MockClient::global([ListEnvironmentVariables::class => MockResponse::make(['message' => 'Not Found'], 404)]);
        standbyCard(['error' => null, 'items.environment_exists' => false, 'items.change' => 'none']);
    });

    it('says it when GitHub does not answer', function (): void {
        MockClient::global([ListEnvironmentVariables::class => MockResponse::make(['message' => 'Down'], 503)]);
        standbyCard(['items' => [], 'error' => fn (?string $error): bool => str_contains((string) $error, '503')]);
    });
});

it('is only read without the clients.standby permission', function (): void {
    Role::query()->where('name', RoleName::Salesperson->value)->sole()->removePermission(PermissionName::ManageClientStandby);
    $this->user = $this->user->fresh();
    $gitHub = gitHubHolds('15');

    standbyCard(['items.label' => 'Tous les quarts d’heure']);
    $this->actingAs($this->user)->get(route('clients.show', 'acme'))->assertInertia(fn (Assert $page) => $page->where('can.standby', false));
    $this->actingAs($this->user)->get(route('clients.standby.edit', 'acme'))->assertForbidden();
    $this->actingAs($this->user)->put(route('clients.standby.update', 'acme'), ['setting' => '15'])->assertForbidden();
    $gitHub->assertNotSent(SaveEnvironmentVariable::class);
});

it('is given to the roles that set the e-mails', function (RoleName $role): void {
    expect(in_array(PermissionName::ManageClientStandby, $role->permissions(), true))
        ->toBe(in_array(PermissionName::ManageClientMail, $role->permissions(), true));
})->with(RoleName::cases());
