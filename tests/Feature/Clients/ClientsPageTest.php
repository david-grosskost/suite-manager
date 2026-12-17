<?php

use App\Enums\ClientStep;
use App\Enums\PermissionName;
use App\Http\Integrations\GitHub\Auth\GitHubCredentials;
use App\Http\Integrations\GitHub\Requests\GetEnvironmentVariable;
use App\Http\Integrations\GitHub\Requests\GetFileContent;
use App\Http\Integrations\GitHub\Requests\GetLatestRelease;
use App\Http\Integrations\GitHub\Requests\ListDeployments;
use App\Http\Integrations\GitHub\Requests\ListDeploymentStatuses;
use App\Http\Integrations\GitHub\Requests\ListInstallationRepositories;
use App\Models\Client;
use App\Models\Server;
use App\Models\User;
use App\Support\Clients\HostResolver;
use Inertia\Testing\AssertableInertia as Assert;
use Saloon\Http\Faking\MockClient;
use Saloon\Http\Faking\MockResponse;
use Saloon\Http\PendingRequest;
use Tests\Fakes\FakeGitHubCredentials;
use Tests\Fakes\FakeHostResolver;

/*
 * The « Clients » page: the clients' productions read from GitHub (faked with
 * a MockClient), matched with the recorded servers, cached a few minutes.
 */

beforeEach(function (): void {
    $this->app->instance(GitHubCredentials::class, new FakeGitHubCredentials);
    $this->app->instance(HostResolver::class, new FakeHostResolver(['vps-one.example.test' => ['203.0.113.7']]));
    $this->admin = User::factory()->administrator()->create();
});

afterEach(function (): void {
    MockClient::destroyGlobal();
});

/**
 * GitHub with two clients: acme (v0.3.0 failed, v0.2.0 in production on
 * vps-one, release v0.3.0) and beta (never deployed, no release, no
 * variables); plus the template, the core and another repository, left out.
 */
function fakeClients(): MockClient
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
        $salesperson = User::factory()->salesperson()->create();

        $this->actingAs($salesperson)->get(route('clients.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Clients/Index')
                ->where('cacheMinutes', 5)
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

it('reads GitHub once for a few minutes, again after « Actualiser »', function (): void {
    $github = fakeClients();

    $this->actingAs($this->admin)->getJson(clientsPage())->assertOk();
    $sent = count($github->getRecordedResponses());

    $this->actingAs($this->admin)->getJson(clientsPage())->assertOk()->assertJsonPath('recordsTotal', 2);
    expect($github->getRecordedResponses())->toHaveCount($sent);

    $this->actingAs($this->admin)->post(route('clients.refresh'))->assertRedirect(route('clients.index'));
    $this->actingAs($this->admin)->getJson(clientsPage())->assertOk();
    expect($github->getRecordedResponses())->toHaveCount($sent * 2);
});

it('keeps the other clients when one cannot be read', function (): void {
    $github = fakeClients();
    $github->addResponses([
        ListDeployments::class => fn (PendingRequest $request): MockResponse => str_contains($request->getUrl(), 'suitecrm-client-acme/')
            ? MockResponse::make(['message' => 'Server Error'], 500)
            : MockResponse::make([]),
    ]);

    $this->actingAs($this->admin)->getJson(clientsPage())
        ->assertOk()
        ->assertJsonPath('recordsTotal', 2)
        ->assertJsonPath('data.0.deployed', null)
        ->assertJsonPath('data.0.error', fn (?string $error): bool => is_string($error) && str_contains($error, '500'))
        ->assertJsonPath('data.1.error', null);
});

it('answers with an error when GitHub cannot be reached', function (): void {
    MockClient::global([
        ListInstallationRepositories::class => MockResponse::make(['message' => 'Bad credentials'], 401),
    ]);

    $this->actingAs($this->admin)->getJson(clientsPage())
        ->assertStatus(502)
        ->assertJsonPath('message', __('clients.index.load_error'));
});
