<?php

use App\Enums\ClientStep;
use App\Enums\ClientStepStatus;
use App\Enums\RoleName;
use App\Http\Integrations\GitHub\Auth\GitHubCredentials;
use App\Models\Client;
use App\Models\ClientMove;
use App\Models\ClientRetirement;
use App\Models\ClientSnapshot;
use App\Models\Demo;
use App\Models\Server;
use App\Models\User;
use App\Support\Clients\HostResolver;
use Illuminate\Support\Facades\Queue;
use Inertia\Testing\AssertableInertia as Assert;
use Saloon\Http\Faking\MockClient;
use Saloon\Http\Faking\MockResponse;
use Tests\Fakes\FakeGitHubCredentials;
use Tests\Fakes\FakeHostResolver;

/*
 * What a role may not see never leaves the server, not even hidden in the
 * page; and what it may see still works without the rest.
 */

beforeEach(function (): void {
    Queue::fake();
    $this->app->instance(GitHubCredentials::class, new FakeGitHubCredentials);
    $this->app->instance(HostResolver::class, new FakeHostResolver);
    MockClient::global(['*' => MockResponse::make(['message' => 'Down'], 503)]);
    config([
        'services.github.owner' => 'example',
        'demos.domain' => 'example.com',
        'services.grafana.url' => 'https://grafana.example.test',
        'services.grafana.token' => 'glsa_test',
    ]);
    $this->server = Server::factory()->create(['name' => 'vps-prod', 'host' => 'vps-prod.example.com', 'hosts_production' => true]);
    ClientSnapshot::factory()->create(['repository' => 'suitecrm-client-acme', 'deploy_host' => $this->server->host]);
});

afterEach(fn () => MockClient::destroyGlobal());

describe('a client\'s page', function (): void {
    it('sends a role only what it may see', function (RoleName $role, bool $monitors, bool $works, bool $retires): void {
        ClientMove::factory()->done()->create();
        Client::factory()->create(['slug' => 'acme', 'repository' => 'suitecrm-client-acme', 'step' => ClientStep::Done, 'promoted_at' => now(), 'production_server_id' => $this->server->id]);
        $filled = fn (bool $expected): Closure => fn (mixed $value): bool => ($value !== null) === $expected;

        $this->actingAs(User::factory()->withRole($role)->create())->get(route('clients.show', 'acme'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Clients/Show')
                ->where('client.slug', 'acme')
                ->where('monitoring', $filled($monitors))
                ->where('backups', $filled($monitors))
                ->where('moveOptions', $filled($works))
                ->where('localInstall', $filled($works))
                ->where('move.cleanup', $filled($works))
                ->where('promotion.path', $filled($works))
                ->where('promotion.server', $filled($works))
                ->where('retireTargets', $filled($retires))
                ->where('can', [
                    'deploy' => $works, 'staging' => $works, 'extensions' => $works, 'mail' => $works, 'standby' => $works,
                    'move' => $works, 'local_install' => $works, 'retire' => $retires, 'scan' => $works,
                ])
                // The parts read after the page, asked for on their own.
                ->reloadOnly(['mail', 'standby', 'runs', 'releases'], fn (Assert $reload) => $reload
                    ->where('mail', $filled($works))
                    ->where('standby', $filled($monitors))
                    ->has('runs.items')
                    ->has('releases.items')));
    })->with([
        'administrator' => [RoleName::Administrator, true, true, true],
        'support' => [RoleName::Support, true, true, false],
        'salesperson' => [RoleName::Salesperson, false, false, false],
        'consultant' => [RoleName::Consultant, true, false, false],
    ]);

    it('lists the retirements for the administrators only', function (RoleName $role): void {
        ClientRetirement::factory()->done()->create(['name' => 'Ancien client']);

        $this->actingAs(User::factory()->withRole($role)->create())->get(route('clients.index'))
            ->assertInertia(fn (Assert $page) => $page->has('retirements', $role === RoleName::Administrator ? 1 : 0));
    })->with(RoleName::cases());
});

describe('a demo\'s page', function (): void {
    it('sends a role only what it may see', function (RoleName $role, bool $makes, bool $develops): void {
        $demo = Demo::factory()->ready()->for($this->server)->create(['slug' => 'atelier-martin', 'mailpit_password' => 'abcd-efgh-jkmn-pqrs']);

        $this->actingAs(User::factory()->withRole($role)->create());

        $this->get(route('demos.show', $demo))->assertOk()
            ->assertDontSee('abcd-efgh-jkmn-pqrs')
            ->assertInertia(fn (Assert $page) => $page
                ->where('demo.mailbox', fn (mixed $mailbox): bool => ($mailbox !== null) === $makes)
                ->where('extensionOptions', fn (mixed $options): bool => (count($options) > 0) === $makes)
                ->where('localInstall', fn (mixed $install): bool => ($install !== null) === $develops)
                ->where('demo.can', [
                    'promote' => $makes, 'retry' => false, 'renew_prospect_password' => $makes, 'add_extensions' => $makes,
                    'retry_extensions' => false, 'update' => $makes, 'local_install' => $develops, 'delete' => $makes,
                    'forget' => false, 'open_database' => $develops,
                ]));

        $this->getJson(route('demos.data', ['draw' => 1, 'start' => 0, 'length' => 25]))->assertOk()
            ->assertJsonPath('recordsTotal', 1)
            ->assertJsonPath('data.0.mailbox.login', $makes ? 'demo' : null);
    })->with([
        'administrator' => [RoleName::Administrator, true, true],
        'support' => [RoleName::Support, true, true],
        'salesperson' => [RoleName::Salesperson, true, false],
        'consultant' => [RoleName::Consultant, false, false],
    ]);
});

it('lets a salesperson follow a client to production, and launch a failed step again', function (): void {
    $salesperson = User::factory()->salesperson()->create();
    $client = Client::factory()->create([
        'step' => ClientStep::Repository,
        'steps' => ['repository' => ['status' => ClientStepStatus::Failed->value]],
        'failure' => 'GitHub est tombé',
        'user_id' => $salesperson->id,
        'production_server_id' => $this->server->id,
    ]);

    $this->actingAs($salesperson)->get(route('clients.show', $client->slug))->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Clients/Creation')
            ->where('client.can.retry', true)
            ->where('canRetire', false)
            ->where('retireTargets', null));
    $this->post(route('clients.retry', $client))->assertRedirect(route('clients.show', $client->slug));

    // Over: the client's own page takes over, at the same address.
    $client->refresh()->forceFill(['step' => ClientStep::Done, 'failure' => null, 'promoted_at' => now()])->save();
    ClientSnapshot::factory()->create(['repository' => $client->repository]);

    $this->get(route('clients.show', $client->slug))->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Clients/Show')
            ->has('promotion.at')
            ->where('can.deploy', false));
});

it('shares with each role the menu it may open', function (RoleName $role, array $menu): void {
    $this->actingAs(User::factory()->withRole($role)->create())->get(route('home'))->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('auth.can', fn (mixed $can): bool => collect($can)->filter()->keys()->sort()->values()->all() === $menu));
})->with([
    'administrator' => [RoleName::Administrator, ['create_demos', 'manage_extensions', 'manage_repositories', 'manage_sales_account', 'manage_servers', 'manage_users', 'view_clients', 'view_demos', 'view_monitoring']],
    'support' => [RoleName::Support, ['create_demos', 'view_clients', 'view_demos', 'view_monitoring']],
    'salesperson' => [RoleName::Salesperson, ['create_demos', 'view_clients', 'view_demos']],
    'consultant' => [RoleName::Consultant, ['view_clients', 'view_demos', 'view_monitoring']],
]);
