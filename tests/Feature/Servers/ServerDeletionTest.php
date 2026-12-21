<?php

use App\Actions\Clients\RefreshClientSnapshots;
use App\Enums\ClientStep;
use App\Http\Integrations\GitHub\Auth\GitHubCredentials;
use App\Http\Integrations\GitHub\Requests\GetEnvironmentVariable;
use App\Http\Integrations\GitHub\Requests\GetFileContent;
use App\Http\Integrations\GitHub\Requests\GetLatestRelease;
use App\Http\Integrations\GitHub\Requests\ListDeployments;
use App\Http\Integrations\GitHub\Requests\ListDeploymentStatuses;
use App\Http\Integrations\GitHub\Requests\ListInstallationRepositories;
use App\Models\Client;
use App\Models\ClientSnapshot;
use App\Models\Demo;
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
 * Deleting a server, only when nothing is installed on it: no demo, no client
 * being created for it, no client's staging or production (the productions
 * read in GitHub, faked with a MockClient). And the « Installations » tab.
 */

beforeEach(function (): void {
    $this->app->instance(GitHubCredentials::class, new FakeGitHubCredentials);
    $this->app->instance(HostResolver::class, new FakeHostResolver(['acme-prod.example.test' => ['203.0.113.7']]));
    $this->admin = User::factory()->administrator()->create();
    $this->server = Server::factory()->create(['name' => 'vps-one', 'host' => '203.0.113.7']);
    config(['demos.domain' => 'example.com']);
});

afterEach(function (): void {
    MockClient::destroyGlobal();
});

/**
 * GitHub with one client, acme: v1.2.0 in production on acme-prod.example.test
 * (DEPLOY_HOST), which resolves to the address vps-one is recorded under.
 * Without clients when $acme is false.
 */
function fakeGitHubClients(bool $acme = true): void
{
    MockClient::global([
        ListInstallationRepositories::class => MockResponse::make([
            'total_count' => $acme ? 1 : 0,
            'repositories' => $acme ? [[
                'name' => 'suitecrm-client-acme',
                'archived' => false,
                'owner' => ['login' => 'example'],
                'html_url' => 'https://github.com/example/suitecrm-client-acme',
            ]] : [],
        ]),
        ListDeployments::class => MockResponse::make([['id' => 1, 'ref' => 'v1.2.0', 'created_at' => '2026-12-10T09:00:00Z']]),
        ListDeploymentStatuses::class => MockResponse::make([
            ['state' => 'success', 'environment_url' => 'https://acme.example.test', 'created_at' => '2026-12-10T09:07:00Z'],
        ]),
        GetEnvironmentVariable::class => fn (PendingRequest $request): MockResponse => str_ends_with($request->getUrl(), '/DEPLOY_HOST')
            ? MockResponse::make(['name' => 'DEPLOY_HOST', 'value' => 'acme-prod.example.test'])
            : MockResponse::make(['name' => 'APP_HOST', 'value' => 'acme.example.test']),
        GetLatestRelease::class => MockResponse::make(['tag_name' => 'v1.2.0', 'published_at' => '2026-12-09T12:00:00Z']),
        GetFileContent::class => MockResponse::make(['content' => base64_encode("# SuiteCRM de Acme Industries\n")]),
    ]);

    // The pages read the clients' snapshots: as the scheduler would record them.
    app(RefreshClientSnapshots::class)->handle();
}

/**
 * Ask to delete vps-one, as the servers list does: its answer.
 *
 * @return array{deleted: bool, message: string}
 */
function deleteServer(): array
{
    /** @var array{deleted: bool, message: string} $answer */
    $answer = test()->actingAs(test()->admin)
        ->deleteJson(route('servers.destroy', test()->server))
        ->assertOk()
        ->json();

    return $answer;
}

describe('delete', function (): void {
    it('lists the servers without reading GitHub, every one with its delete button', function (): void {
        $mockClient = MockClient::global([]);

        $this->actingAs($this->admin)
            ->getJson(route('servers.data', ['draw' => 1, 'start' => 0, 'length' => 25]))
            ->assertOk()
            ->assertJsonPath('data.0.can.delete', true)
            ->assertJsonMissingPath('data.0.delete_blocked_by');

        $mockClient->assertNothingSent();
    });

    it('deletes a server with nothing installed', function (): void {
        fakeGitHubClients(acme: false);

        expect(deleteServer())->toBe(['deleted' => true, 'message' => 'Le serveur vps-one est supprimé.'])
            ->and(Server::query()->count())->toBe(0);
    });

    it('keeps a server with a demo, whatever its state', function (): void {
        fakeGitHubClients(acme: false);
        Demo::factory()->for($this->server)->failed()->create();

        expect(deleteServer())->toBe([
            'deleted' => false,
            'message' => 'Suppression impossible : des projets sont installés sur le serveur vps-one (1 démo installée).',
        ])->and($this->server->fresh())->not->toBeNull();
    });

    it('keeps a server a client is being created for', function (): void {
        fakeGitHubClients(acme: false);
        Client::factory()->create(['staging_server_id' => $this->server->id, 'step' => ClientStep::Init]);

        expect(deleteServer()['message'])->toBe('Suppression impossible : des projets sont installés sur le serveur vps-one (1 préproduction installée).')
            ->and($this->server->fresh())->not->toBeNull();
    });

    it('keeps a server GitHub deploys a production to, matched by its address', function (): void {
        fakeGitHubClients();
        Demo::factory()->for($this->server)->count(2)->create();

        expect(deleteServer()['message'])->toBe('Suppression impossible : des projets sont installés sur le serveur vps-one (2 démos et 1 production installées).')
            ->and($this->server->fresh())->not->toBeNull();
    });

    it('keeps every server while the clients were never read in GitHub', function (): void {
        MockClient::global([
            ListInstallationRepositories::class => MockResponse::make(['message' => 'Bad credentials'], 401),
        ]);
        expect(fn () => app(RefreshClientSnapshots::class)->handle())->toThrow(Exception::class);

        $answer = deleteServer();

        expect($answer['deleted'])->toBeFalse()
            ->and($answer['message'])->toStartWith('Suppression impossible de vps-one : les clients n’ont pas pu être lus dans GitHub')
            ->and($this->server->fresh())->not->toBeNull();
    });

    it('keeps every server while a client could not be read at the last refresh', function (): void {
        fakeGitHubClients(acme: false);
        ClientSnapshot::factory()->create(['repository' => 'suitecrm-client-beta', 'error' => 'GitHub : 502 Bad Gateway']);

        $answer = deleteServer();

        expect($answer['deleted'])->toBeFalse()
            ->and($answer['message'])->toContain('suitecrm-client-beta')
            ->and($this->server->fresh())->not->toBeNull();
    });

    it('is refused to people who do not manage servers', function (): void {
        $this->actingAs(User::factory()->limitedToOwnDemos()->create())
            ->deleteJson(route('servers.destroy', $this->server))
            ->assertForbidden();

        expect($this->server->fresh())->not->toBeNull();
    });
});

describe('installations tab', function (): void {
    it('lists the demos, stagings and productions, after the page', function (): void {
        fakeGitHubClients();
        $demo = Demo::factory()->for($this->server)->ready()->create(['client_name' => 'Boulangerie Dupont', 'slug' => 'boulangerie-dupont']);
        Client::factory()->create([
            'name' => 'Atelier Martin',
            'slug' => 'atelier-martin',
            'staging_server_id' => $this->server->id,
            'step' => ClientStep::Done,
        ]);

        $this->actingAs($this->admin)->get(route('servers.edit', $this->server))
            ->assertInertia(fn (Assert $page) => $page
                ->component('Servers/Edit')
                ->missing('installations')
                ->loadDeferredProps(fn (Assert $reload) => $reload
                    ->where('installations.count', 3)
                    ->where('installations.error', null)
                    ->where('installations.demos.0', [
                        'name' => 'Boulangerie Dupont',
                        'url' => 'https://demo-boulangerie-dupont.example.com',
                        'state' => 'Prête',
                        'href' => route('demos.show', $demo),
                    ])
                    ->where('installations.stagings.0', [
                        'name' => 'Atelier Martin',
                        'url' => 'https://staging-atelier-martin.example.com',
                        'state' => 'Créée',
                        'href' => route('clients.show', 'atelier-martin'),
                    ])
                    ->where('installations.productions.0', [
                        'name' => 'Acme Industries',
                        'url' => 'https://acme.example.test',
                        'state' => 'v1.2.0',
                        'href' => route('clients.show', 'acme'),
                    ])));
    });

    it('says when nothing is installed', function (): void {
        fakeGitHubClients(acme: false);

        $this->actingAs($this->admin)->get(route('servers.edit', $this->server))
            ->assertInertia(fn (Assert $page) => $page->loadDeferredProps(fn (Assert $reload) => $reload
                ->where('installations.count', 0)
                ->where('installations.demos', [])
                ->where('installations.stagings', [])
                ->where('installations.productions', [])));
    });
});
