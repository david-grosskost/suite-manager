<?php

use App\Actions\Clients\ReadClients;
use App\Enums\ClientStep;
use App\Http\Integrations\GitHub\Auth\GitHubCredentials;
use App\Http\Integrations\GitHub\Requests\GetEnvironmentVariable;
use App\Http\Integrations\GitHub\Requests\GetFileContent;
use App\Http\Integrations\GitHub\Requests\GetLatestRelease;
use App\Http\Integrations\GitHub\Requests\ListDeployments;
use App\Http\Integrations\GitHub\Requests\ListDeploymentStatuses;
use App\Http\Integrations\GitHub\Requests\ListInstallationRepositories;
use App\Models\Client;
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
}

/**
 * vps-one's row in the servers list.
 *
 * @return array<string, mixed>
 */
function serverRow(): array
{
    /** @var list<array<string, mixed>> $rows */
    $rows = test()->actingAs(test()->admin)
        ->getJson(route('servers.data', ['draw' => 1, 'start' => 0, 'length' => 25]))
        ->assertOk()
        ->json('data');

    return collect($rows)->firstWhere('name', 'vps-one');
}

describe('delete', function (): void {
    it('deletes a server with nothing installed', function (): void {
        fakeGitHubClients(acme: false);

        expect(serverRow()['delete_blocked_by'])->toBeNull();

        $this->actingAs($this->admin)->delete(route('servers.destroy', $this->server))
            ->assertRedirect(route('servers.index'))
            ->assertInertiaFlash('success', 'Le serveur vps-one est supprimé.');

        expect(Server::query()->count())->toBe(0);
    });

    it('keeps a server with a demo, whatever its state', function (): void {
        fakeGitHubClients(acme: false);
        Demo::factory()->for($this->server)->failed()->create();

        expect(serverRow()['delete_blocked_by'])->toBe('1 démo installée');

        $this->actingAs($this->admin)->delete(route('servers.destroy', $this->server))
            ->assertInertiaFlash('error', 'Le serveur vps-one n’est pas supprimé : 1 démo installée.');

        expect($this->server->fresh())->not->toBeNull();
    });

    it('keeps a server a client is being created for', function (): void {
        fakeGitHubClients(acme: false);
        Client::factory()->create(['staging_server_id' => $this->server->id, 'step' => ClientStep::Init]);

        expect(serverRow()['delete_blocked_by'])->toBe('1 préproduction installée');

        $this->actingAs($this->admin)->delete(route('servers.destroy', $this->server))
            ->assertInertiaFlash('error', 'Le serveur vps-one n’est pas supprimé : 1 préproduction installée.');

        expect($this->server->fresh())->not->toBeNull();
    });

    it('keeps a server GitHub deploys a production to, matched by its address', function (): void {
        fakeGitHubClients();
        Demo::factory()->for($this->server)->count(2)->create();

        expect(serverRow()['delete_blocked_by'])->toBe('2 démos et 1 production installées');

        $this->actingAs($this->admin)->delete(route('servers.destroy', $this->server))
            ->assertInertiaFlash('error', 'Le serveur vps-one n’est pas supprimé : 2 démos et 1 production installées.');

        expect($this->server->fresh())->not->toBeNull();
    });

    it('keeps every server while the clients cannot be read in GitHub', function (): void {
        MockClient::global([
            ListInstallationRepositories::class => MockResponse::make(['message' => 'Bad credentials'], 401),
        ]);

        expect(serverRow()['delete_blocked_by'])->toStartWith('Les clients n’ont pas pu être lus dans GitHub');

        $this->actingAs($this->admin)->delete(route('servers.destroy', $this->server));

        expect($this->server->fresh())->not->toBeNull();
    });

    it('is refused to people who do not manage servers', function (): void {
        $this->actingAs(User::factory()->limitedToOwnDemos()->create())
            ->delete(route('servers.destroy', $this->server))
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
        cache()->forget(ReadClients::CACHE_KEY);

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
