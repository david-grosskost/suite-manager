<?php

use App\Enums\RoleName;
use App\Models\HostingProvider;
use App\Models\Server;
use App\Models\User;
use Database\Seeders\HostingProviderSeeder;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function (): void {
    $this->admin = User::factory()->administrator()->create();
});

/**
 * A page of the providers list, as DataTable.vue asks for it.
 *
 * @param  array<string, mixed>  $parameters
 * @return array<string, mixed>
 */
function providersPage(array $parameters = []): array
{
    return ['draw' => 1, 'start' => 0, 'length' => 25, 'status' => 'active', ...$parameters];
}

describe('access', function (): void {
    it('is refused to people without the servers.manage permission', function (RoleName $role): void {
        $user = User::factory()->withRole($role)->create();
        $provider = HostingProvider::factory()->create();

        $this->actingAs($user)->get(route('hosting-providers.index'))->assertForbidden();
        $this->actingAs($user)->get(route('hosting-providers.data', providersPage()))->assertForbidden();
        $this->actingAs($user)->post(route('hosting-providers.store'), ['name' => 'Scaleway'])->assertForbidden();
        $this->actingAs($user)->put(route('hosting-providers.update', $provider), ['name' => 'Scaleway'])->assertForbidden();
        $this->actingAs($user)->post(route('hosting-providers.deactivate', $provider))->assertForbidden();

        expect(HostingProvider::query()->count())->toBe(1);
    })->with([RoleName::Developer, RoleName::Consultant, RoleName::Salesperson]);
});

describe('list', function (): void {
    it('gives the page the number of providers in each tab', function (): void {
        HostingProvider::factory()->count(2)->create();
        HostingProvider::factory()->deactivated()->create();

        $this->actingAs($this->admin)->get(route('hosting-providers.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('HostingProviders/Index')
                ->where('counts', ['active' => 2, 'deactivated' => 1]));
    });

    it('sends the providers of the tab, with their number of servers', function (): void {
        $ovh = HostingProvider::factory()->create(['name' => 'OVH']);
        Server::factory()->count(2)->for($ovh)->create();
        HostingProvider::factory()->create(['name' => 'Hostinger']);
        HostingProvider::factory()->deactivated()->create(['name' => 'Old']);

        $this->actingAs($this->admin)->getJson(route('hosting-providers.data', providersPage()))
            ->assertOk()
            ->assertJsonPath('recordsTotal', 2)
            ->assertJsonPath('data.0.name', 'Hostinger')
            ->assertJsonPath('data.0.servers_count', 0)
            ->assertJsonPath('data.1.name', 'OVH')
            ->assertJsonPath('data.1.servers_count', 2);

        $this->actingAs($this->admin)->getJson(route('hosting-providers.data', providersPage(['search' => 'ost'])))
            ->assertJsonPath('recordsFiltered', 1)
            ->assertJsonPath('data.0.name', 'Hostinger');
    });
});

describe('create and edit', function (): void {
    it('adds a provider', function (): void {
        $this->actingAs($this->admin)->post(route('hosting-providers.store'), ['name' => '  Scaleway '])
            ->assertRedirect(route('hosting-providers.index'))
            ->assertInertiaFlash('success', 'L’hébergeur Scaleway est enregistré.');

        expect(HostingProvider::query()->sole()->name)->toBe('Scaleway');
    });

    it('refuses an empty or taken name', function (): void {
        HostingProvider::factory()->deactivated()->create(['name' => 'OVH']);

        $this->actingAs($this->admin)->post(route('hosting-providers.store'), ['name' => ''])
            ->assertSessionHasErrors('name');
        $this->actingAs($this->admin)->post(route('hosting-providers.store'), ['name' => 'OVH'])
            ->assertSessionHasErrors('name');
    });

    it('gives the edit form the number of servers of the provider', function (): void {
        $provider = HostingProvider::factory()->create();
        Server::factory()->for($provider)->create();
        Server::factory()->for($provider)->retired()->create();

        $this->actingAs($this->admin)->get(route('hosting-providers.edit', $provider))
            ->assertInertia(fn (Assert $page) => $page->where('provider.servers_count', 2));
    });

    it('renames a provider, keeping its own name allowed', function (): void {
        $provider = HostingProvider::factory()->create(['name' => 'Ovh']);

        $this->actingAs($this->admin)->get(route('hosting-providers.edit', $provider))
            ->assertInertia(fn (Assert $page) => $page->component('HostingProviders/Edit')->where('provider.name', 'Ovh'));

        $this->actingAs($this->admin)->put(route('hosting-providers.update', $provider), ['name' => 'OVH'])
            ->assertSessionHasNoErrors();
        $this->actingAs($this->admin)->put(route('hosting-providers.update', $provider), ['name' => 'OVH'])
            ->assertSessionHasNoErrors();

        expect($provider->refresh()->name)->toBe('OVH');
    });
});

describe('deactivate and reactivate', function (): void {
    it('stops offering a provider, its servers keeping it, and offers it again', function (): void {
        $provider = HostingProvider::factory()->create(['name' => 'OVH']);
        $server = Server::factory()->for($provider)->create();

        $this->actingAs($this->admin)->post(route('hosting-providers.deactivate', $provider))
            ->assertInertiaFlash('success', 'L’hébergeur OVH est désactivé.');
        expect($provider->refresh()->isActive())->toBeFalse()
            ->and($server->refresh()->hosting_provider_id)->toBe($provider->id);

        $this->actingAs($this->admin)->post(route('hosting-providers.deactivate', $provider))->assertForbidden();

        $this->actingAs($this->admin)->post(route('hosting-providers.reactivate', $provider))
            ->assertInertiaFlash('success', 'L’hébergeur OVH est réactivé.');
        expect($provider->refresh()->isActive())->toBeTrue();
    });
});

it('seeds OVH and Hostinger once', function (): void {
    $this->seed(HostingProviderSeeder::class);
    $this->seed(HostingProviderSeeder::class);

    expect(HostingProvider::query()->orderBy('name')->pluck('name')->all())->toBe(['Hostinger', 'OVH']);
});
