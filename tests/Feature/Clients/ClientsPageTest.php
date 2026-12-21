<?php

use App\Actions\Clients\RefreshClientSnapshots;
use App\Enums\ClientStep;
use App\Enums\PermissionName;
use App\Http\Integrations\GitHub\Auth\GitHubCredentials;
use App\Http\Integrations\GitHub\Requests\GetEnvironmentVariable;
use App\Http\Integrations\GitHub\Requests\GetFileContent;
use App\Http\Integrations\GitHub\Requests\GetLatestRelease;
use App\Http\Integrations\GitHub\Requests\ListDeployments;
use App\Http\Integrations\GitHub\Requests\ListDeploymentStatuses;
use App\Http\Integrations\GitHub\Requests\ListInstallationRepositories;
use App\Jobs\RefreshClientsInBackground;
use App\Models\Client;
use App\Models\ClientSnapshot;
use App\Models\Server;
use App\Models\User;
use App\Support\Clients\ClientRefresh;
use App\Support\Clients\HostResolver;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Queue;
use Inertia\Testing\AssertableInertia as Assert;
use Saloon\Http\Faking\MockClient;
use Saloon\Http\Faking\MockResponse;
use Saloon\Http\PendingRequest;
use Tests\Fakes\FakeGitHubCredentials;
use Tests\Fakes\FakeHostResolver;

/*
 * The « Clients » page: the clients' productions read from GitHub (faked with
 * a MockClient) in the background, recorded as snapshots, then shown from the
 * database only, matched with the recorded servers.
 */

beforeEach(function (): void {
    $this->app->instance(GitHubCredentials::class, new FakeGitHubCredentials);
    $this->app->instance(HostResolver::class, new FakeHostResolver(['vps-one.example.test' => ['203.0.113.7'], 'vps-two.example.test' => ['203.0.113.8']]));
    $this->admin = User::factory()->administrator()->create();
});

afterEach(function (): void {
    MockClient::destroyGlobal();
});

/**
 * GitHub with two clients: acme (v0.3.0 failed, v0.2.0 in production on
 * vps-one, release v0.3.0, staging on vps-two) and beta (never deployed, no
 * release, no variables); plus the template, the core and another repository,
 * left out. Then the snapshots are recorded, as the scheduler would.
 */
function fakeClients(): MockClient
{
    $gitHub = fakeClientsGitHub();
    app(RefreshClientSnapshots::class)->handle();

    return $gitHub;
}

function fakeClientsGitHub(): MockClient
{
    $repository = fn (string $name): array => [
        'name' => $name,
        'archived' => false,
        'owner' => ['login' => 'example'],
        'html_url' => "https://github.com/example/{$name}",
    ];

    $acme = fn (PendingRequest $request): bool => str_contains($request->getUrl(), 'suitecrm-client-acme/');

    return MockClient::global([
        ListInstallationRepositories::class => MockResponse::make([
            'total_count' => 5,
            'repositories' => [
                $repository('suitecrm-core'),
                $repository('suitecrm-client-template'),
                $repository('suitecrm-client-beta'),
                $repository('suitecrm-client-acme'),
                $repository('server'),
            ],
        ]),
        ListDeployments::class => fn (PendingRequest $request): MockResponse => $acme($request)
            ? MockResponse::make([
                ['id' => 3, 'ref' => 'v0.3.0', 'created_at' => '2026-12-16T09:00:00Z'],
                ['id' => 2, 'ref' => 'v0.2.0', 'created_at' => '2026-12-10T09:00:00Z'],
                ['id' => 1, 'ref' => 'v0.1.0', 'created_at' => '2026-12-01T09:00:00Z'],
            ])
            : MockResponse::make([]),
        ListDeploymentStatuses::class => fn (PendingRequest $request): MockResponse => match (true) {
            str_ends_with($request->getUrl(), '/deployments/3/statuses') => MockResponse::make([
                ['state' => 'failure', 'environment_url' => '', 'created_at' => '2026-12-16T09:05:00Z'],
                ['state' => 'in_progress', 'environment_url' => '', 'created_at' => '2026-12-16T09:01:00Z'],
            ]),
            str_ends_with($request->getUrl(), '/deployments/2/statuses') => MockResponse::make([
                ['state' => 'success', 'environment_url' => 'https://acme.example.test', 'created_at' => '2026-12-10T09:07:00Z'],
                ['state' => 'in_progress', 'environment_url' => '', 'created_at' => '2026-12-10T09:01:00Z'],
            ]),
            default => MockResponse::make([
                ['state' => 'inactive', 'environment_url' => '', 'created_at' => '2026-12-10T09:07:00Z'],
                ['state' => 'success', 'environment_url' => 'https://acme.example.test', 'created_at' => '2026-12-01T09:07:00Z'],
            ]),
        },
        GetEnvironmentVariable::class => fn (PendingRequest $request): MockResponse => match (true) {
            ! $acme($request) => MockResponse::make(['message' => 'Not Found'], 404),
            str_ends_with($request->getUrl(), '/environments/staging/variables/DEPLOY_HOST') => MockResponse::make(['name' => 'DEPLOY_HOST', 'value' => 'vps-two.example.test']),
            str_contains($request->getUrl(), '/environments/staging/') => MockResponse::make(['message' => 'Not Found'], 404),
            str_ends_with($request->getUrl(), '/DEPLOY_HOST') => MockResponse::make(['name' => 'DEPLOY_HOST', 'value' => 'vps-one.example.test']),
            default => MockResponse::make(['name' => 'APP_HOST', 'value' => 'acme.example.test']),
        },
        GetLatestRelease::class => fn (PendingRequest $request): MockResponse => $acme($request)
            ? MockResponse::make(['tag_name' => 'v0.3.0', 'published_at' => '2026-12-15T12:00:00Z'])
            : MockResponse::make(['message' => 'Not Found'], 404),
        // The README's title, written by client@init: acme's only.
        GetFileContent::class => fn (PendingRequest $request): MockResponse => $acme($request)
            ? MockResponse::make(['content' => base64_encode("# SuiteCRM de Acme Industries\n\nLe SuiteCRM d'Acme.\n")])
            : MockResponse::make(['message' => 'Not Found'], 404),
    ]);
}

/**
 * The first page of the list, as DataTables asks for it.
 *
 * @param  array<string, mixed>  $query
 */
function clientsPage(array $query = []): string
{
    return route('clients.data', ['draw' => 1, 'start' => 0, 'length' => 25, ...$query]);
}

describe('access', function (): void {
    it('is refused without the clients.view permission', function (): void {
        $user = User::factory()->withPermissions(PermissionName::ViewAllDemos)->create();

        $this->actingAs($user)->get(route('clients.index'))->assertForbidden();
        $this->actingAs($user)->getJson(clientsPage())->assertForbidden();
        $this->actingAs($user)->post(route('clients.refresh'))->assertForbidden();

        $this->actingAs($user)->get(route('home'))
            ->assertInertia(fn (Assert $page) => $page->where('auth.can.view_clients', false));
    });

    it('is open to every role for now', function (): void {
        // Never read yet: the page asks for a refresh, kept in the fake queue.
        Queue::fake();
        $salesperson = User::factory()->salesperson()->create();

        $this->actingAs($salesperson)->get(route('clients.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Clients/Index')
                ->has('refreshedAt')
                ->has('refreshing')
                ->where('auth.can.view_clients', true));
    });

    it('sends guests to the sign-in page', function (): void {
        $this->get(route('clients.index'))->assertRedirect(route('login'));
    });
});

it('lists the client repositories, without the template', function (): void {
    fakeClients();

    $this->actingAs($this->admin)->getJson(clientsPage())
        ->assertOk()
        ->assertJsonPath('recordsTotal', 2)
        ->assertJsonPath('data.0.slug', 'acme')
        ->assertJsonPath('data.0.html_url', 'https://github.com/example/suitecrm-client-acme')
        ->assertJsonPath('data.1.slug', 'beta');
});

it('shows the last successful deployment and a newer release', function (): void {
    fakeClients();

    $this->actingAs($this->admin)->getJson(clientsPage())
        ->assertJsonPath('data.0.deployed.version', 'v0.2.0')
        ->assertJsonPath('data.0.deployed.at', '2026-12-10T09:07:00+00:00')
        ->assertJsonPath('data.0.production_url', 'https://acme.example.test')
        ->assertJsonPath('data.0.release', ['tag' => 'v0.3.0', 'at' => '2026-12-15T12:00:00+00:00', 'newer' => true])
        ->assertJsonPath('data.0.error', null);
});

it('names each client: as recorded, else by its README, else by its slug', function (): void {
    fakeClients();

    $this->actingAs($this->admin)->getJson(clientsPage())
        ->assertJsonPath('data.0.name', 'Acme Industries')
        ->assertJsonPath('data.1.name', 'beta');

    $server = Server::factory()->create(['hosts_production' => true]);
    Client::factory()->create([
        'name' => 'Bêta & Fils', 'slug' => 'beta', 'repository' => 'suitecrm-client-beta', 'step' => ClientStep::Done,
        'production_server_id' => $server->id, 'staging_server_id' => $server->id, 'user_id' => $this->admin->id,
    ]);

    $this->actingAs($this->admin)->getJson(clientsPage())
        ->assertJsonPath('data.0.name', 'Acme Industries')
        ->assertJsonPath('data.1.name', 'Bêta & Fils');

    $this->actingAs($this->admin)->get(route('clients.show', 'acme'))
        ->assertInertia(fn (Assert $page) => $page->where('client.name', 'Acme Industries'));
});

it('matches the production with the recorded server', function (): void {
    fakeClients();
    $server = Server::factory()->create(['name' => 'vps-one', 'host' => 'vps-one.example.test']);

    $this->actingAs($this->admin)->getJson(clientsPage())
        ->assertJsonPath('data.0.deploy_host', 'vps-one.example.test')
        ->assertJsonPath('data.0.server', ['id' => $server->id, 'name' => 'vps-one'])
        ->assertJsonPath('data.1.server', null);
});

it('matches a server recorded by its IP address', function (): void {
    fakeClients();
    $server = Server::factory()->create(['name' => 'vps-one', 'host' => '203.0.113.7']);

    $this->actingAs($this->admin)->getJson(clientsPage())
        ->assertJsonPath('data.0.server', ['id' => $server->id, 'name' => 'vps-one']);
});

it('keeps the address of a server that is not recorded', function (): void {
    fakeClients();

    $this->actingAs($this->admin)->getJson(clientsPage())
        ->assertJsonPath('data.0.deploy_host', 'vps-one.example.test')
        ->assertJsonPath('data.0.server', null);
});

it('shows a client never deployed', function (): void {
    fakeClients();

    $this->actingAs($this->admin)->getJson(clientsPage())
        ->assertJsonPath('data.1.slug', 'beta')
        ->assertJsonPath('data.1.deployed', null)
        ->assertJsonPath('data.1.release', null)
        ->assertJsonPath('data.1.production_url', null)
        ->assertJsonPath('data.1.error', null);
});

it('searches and sorts on the server', function (): void {
    fakeClients();

    $this->actingAs($this->admin)->getJson(clientsPage(['search' => 'beta']))
        ->assertJsonPath('recordsTotal', 2)
        ->assertJsonPath('recordsFiltered', 1)
        ->assertJsonPath('data.0.slug', 'beta');

    $this->actingAs($this->admin)->getJson(clientsPage(['order' => [['column' => 'name', 'dir' => 'desc']]]))
        ->assertJsonPath('data.0.slug', 'beta');
});

it('reads the database only: never GitHub', function (): void {
    fakeClients();
    $server = Server::factory()->create(['name' => 'vps-one', 'host' => 'vps-one.example.test']);

    // Any request to GitHub now fails (no answer is faked) and is recorded.
    MockClient::destroyGlobal();
    $untouched = MockClient::global([]);

    $this->actingAs($this->admin)->get(route('clients.index'))->assertOk();
    $this->actingAs($this->admin)->getJson(clientsPage())
        ->assertOk()
        ->assertJsonPath('recordsTotal', 2)
        ->assertJsonPath('data.0.deployed.version', 'v0.2.0')
        ->assertJsonPath('data.0.server', ['id' => $server->id, 'name' => 'vps-one']);
    $this->actingAs($this->admin)->get(route('clients.show', 'acme'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('client.deployed.version', 'v0.2.0'));

    $untouched->assertNothingSent();
});

it('keeps the former values of a client that cannot be read, with the reason', function (): void {
    $github = fakeClients();
    $github->addResponses([
        ListDeployments::class => fn (PendingRequest $request): MockResponse => str_contains($request->getUrl(), 'suitecrm-client-acme/')
            ? MockResponse::make(['message' => 'Server Error'], 500)
            : MockResponse::make([]),
    ]);

    app(RefreshClientSnapshots::class)->handle();

    $this->actingAs($this->admin)->getJson(clientsPage())
        ->assertOk()
        ->assertJsonPath('recordsTotal', 2)
        ->assertJsonPath('data.0.deployed.version', 'v0.2.0')
        ->assertJsonPath('data.0.error', fn (?string $error): bool => is_string($error) && str_contains($error, '500'))
        ->assertJsonPath('data.1.error', null);
});

it('keeps every snapshot when GitHub cannot be reached', function (): void {
    fakeClients();
    $refreshedAt = app(ClientRefresh::class)->refreshedAt();
    MockClient::destroyGlobal();
    MockClient::global([
        ListInstallationRepositories::class => MockResponse::make(['message' => 'Bad credentials'], 401),
    ]);

    expect(fn () => app(RefreshClientSnapshots::class)->handle())->toThrow(Exception::class)
        ->and(app(ClientRefresh::class)->refreshedAt())->toEqual($refreshedAt);

    $this->actingAs($this->admin)->getJson(clientsPage())
        ->assertOk()
        ->assertJsonPath('recordsTotal', 2);
});

it('forgets the repositories gone from GitHub', function (): void {
    fakeClients();
    ClientSnapshot::factory()->create(['repository' => 'suitecrm-client-gone']);

    app(RefreshClientSnapshots::class)->handle();

    expect(ClientSnapshot::query()->pluck('repository')->sort()->values()->all())
        ->toBe(['suitecrm-client-acme', 'suitecrm-client-beta']);
});

describe('the refresh', function (): void {
    it('runs in the background from « Actualiser », once at a time', function (): void {
        Queue::fake();
        cache()->forever(ClientRefresh::REFRESHED_AT_KEY, now()->subHour()->toIso8601String());

        $this->actingAs($this->admin)->post(route('clients.refresh'))->assertRedirect(route('clients.index'));
        $this->actingAs($this->admin)->post(route('clients.refresh'))
            ->assertInertiaFlash('error', __('clients.flash.refresh_running'));

        Queue::assertPushed(RefreshClientsInBackground::class, 1);
        Queue::assertPushed(RefreshClientsInBackground::class, fn (RefreshClientsInBackground $job): bool => $job->repository === null);

        $this->actingAs($this->admin)->get(route('clients.index'))
            ->assertInertia(fn (Assert $page) => $page->where('refreshing', true));
    });

    it('records every client, then says when, and lowers its flag', function (): void {
        fakeClientsGitHub();
        expect(app(ClientRefresh::class)->start())->toBeTrue();

        app()->call([new RefreshClientsInBackground, 'handle']);

        expect(ClientSnapshot::query()->count())->toBe(2);
        $this->actingAs($this->admin)->get(route('clients.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('refreshing', false)
                ->where('refreshedAt', fn (?string $date): bool => $date !== null && now()->diffInSeconds($date, true) < 60));
    });

    it('starts by itself when the clients were never read', function (): void {
        Queue::fake();

        $this->actingAs($this->admin)->get(route('clients.index'))
            ->assertInertia(fn (Assert $page) => $page->where('refreshedAt', null)->where('refreshing', true));

        Queue::assertPushed(RefreshClientsInBackground::class, 1);
    });

    it('runs every 10 minutes in production', function (): void {
        $events = array_filter(
            app(Schedule::class)->events(),
            fn (Event $event): bool => str_contains((string) $event->command, 'clients:refresh'),
        );

        expect($events)->toHaveCount(1);
        $event = array_values($events)[0];
        expect($event->expression)->toBe('*/10 * * * *')
            ->and($event->environments)->toBe(['production']);
    });

    it('is a command too', function (): void {
        fakeClientsGitHub();

        $this->artisan('clients:refresh')
            ->expectsOutputToContain('2 client(s) lu(s) dans GitHub, 0 en erreur.')
            ->assertSuccessful();

        expect(ClientSnapshot::query()->count())->toBe(2)
            ->and(app(ClientRefresh::class)->isRunning())->toBeFalse();
    });
});

describe('the column Version', function (): void {
    it('says when a newer version is available', function (): void {
        fakeClients();

        $this->actingAs($this->admin)->getJson(clientsPage())
            ->assertJsonPath('data.0.deployed', ['version' => 'v0.2.0', 'at' => '2026-12-10T09:07:00+00:00'])
            ->assertJsonPath('data.0.release.tag', 'v0.3.0')
            ->assertJsonPath('data.0.release.newer', true);
    });

    it('shows the deployed version, not main installed by « Installer des extensions » after it', function (): void {
        fakeClients()->addResponses([
            ListDeployments::class => MockResponse::make([
                ['id' => 5, 'ref' => 'main', 'created_at' => '2026-12-18T18:00:00Z'],
                ['id' => 4, 'ref' => 'v0.6.2', 'created_at' => '2026-12-17T10:00:00Z'],
            ]),
            ListDeploymentStatuses::class => fn (PendingRequest $request): MockResponse => str_ends_with($request->getUrl(), '/deployments/5/statuses')
                ? MockResponse::make([['state' => 'success', 'environment_url' => 'https://acme.example.test', 'created_at' => '2026-12-18T18:11:00Z']])
                // GitHub marks the version's deployment inactive once main's succeeded.
                : MockResponse::make([
                    ['state' => 'inactive', 'environment_url' => 'https://acme.example.test', 'created_at' => '2026-12-18T18:11:00Z'],
                    ['state' => 'success', 'environment_url' => 'https://acme.example.test', 'created_at' => '2026-12-17T10:06:00Z'],
                ]),
        ]);

        app(RefreshClientSnapshots::class)->handle();

        $this->actingAs($this->admin)->getJson(clientsPage())
            ->assertJsonPath('data.0.slug', 'acme')
            ->assertJsonPath('data.0.deployed', ['version' => 'v0.6.2', 'at' => '2026-12-17T10:06:00+00:00']);
    });

    it('says nothing more when the latest version is deployed', function (): void {
        ClientSnapshot::factory()->create(['repository' => 'suitecrm-client-up', 'deployed_version' => 'v1.0.0', 'latest_release' => 'v1.0.0']);

        $this->actingAs($this->admin)->getJson(clientsPage())
            ->assertJsonPath('data.0.deployed.version', 'v1.0.0')
            ->assertJsonPath('data.0.release.newer', false);
    });

    it('sorts on the date of the deployment', function (): void {
        ClientSnapshot::factory()->create(['repository' => 'suitecrm-client-old', 'deployed_at' => now()->subYear()]);
        ClientSnapshot::factory()->create(['repository' => 'suitecrm-client-new', 'deployed_at' => now()->subDay()]);

        $this->actingAs($this->admin)->getJson(clientsPage(['order' => [['column' => 'deployed', 'dir' => 'desc']]]))
            ->assertJsonPath('data.0.slug', 'new');
    });
});

describe('the hosting of a client', function (): void {
    it('shows the production\'s server, its standby and the staging\'s', function (): void {
        fakeClients();
        $standby = Server::factory()->create(['name' => 'vps-two', 'host' => 'vps-two.example.test']);
        $production = Server::factory()->create(['name' => 'vps-one', 'host' => 'vps-one.example.test', 'standby_server_id' => $standby->id]);

        $this->actingAs($this->admin)->get(route('clients.show', 'acme'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('client.server', ['id' => $production->id, 'name' => 'vps-one'])
                ->where('client.standby_server', ['id' => $standby->id, 'name' => 'vps-two'])
                ->where('client.staging', ['host' => 'vps-two.example.test', 'server' => ['id' => $standby->id, 'name' => 'vps-two']]));
    });

    it('matches the staging\'s server by its IP address too', function (): void {
        fakeClients();
        $server = Server::factory()->create(['name' => 'vps-two', 'host' => '203.0.113.8']);

        $this->actingAs($this->admin)->get(route('clients.show', 'acme'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('client.staging', ['host' => 'vps-two.example.test', 'server' => ['id' => $server->id, 'name' => 'vps-two']]));
    });

    it('says when there is no staging nor standby', function (): void {
        fakeClients();

        $this->actingAs($this->admin)->get(route('clients.show', 'beta'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('client.server', null)
                ->where('client.standby_server', null)
                ->where('client.staging', null));
    });
});
