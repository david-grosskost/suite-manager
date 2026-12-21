<?php

use App\Models\HostingProvider;
use App\Models\Server;
use App\Models\User;
use App\Support\Clients\ClientRefresh;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function (): void {
    $this->admin = User::factory()->administrator()->create();
    $this->ovh = HostingProvider::factory()->create(['name' => 'OVH']);

    // What is installed: the clients' snapshots, read once, none here.
    cache()->forever(ClientRefresh::REFRESHED_AT_KEY, now()->toIso8601String());
});

/**
 * A valid server form, with the given fields changed.
 *
 * @param  array<string, mixed>  $fields
 * @return array<string, mixed>
 */
function serverForm(array $fields = []): array
{
    return [
        'name' => 'vps-ovh',
        'host' => 'vps-ovh.example.com',
        'hosting_provider_id' => HostingProvider::query()->where('name', 'OVH')->value('id'),
        'ssh_host_key' => 'ssh-ed25519 AAAAC3NzaC1lZDI1NTE5AAAAIExampleExampleExampleExampleExampleEx',
        'hosts_demos' => true,
        'hosts_staging' => false,
        'hosts_production' => true,
        ...$fields,
    ];
}

/**
 * A page of the servers list, as DataTable.vue asks for it.
 *
 * @param  array<string, mixed>  $parameters
 * @return array<string, mixed>
 */
function serversPage(array $parameters = []): array
{
    return ['draw' => 1, 'start' => 0, 'length' => 25, ...$parameters];
}

describe('access', function (): void {
    it('is refused to people without the servers.manage permission', function (): void {
        $user = User::factory()->limitedToOwnDemos()->create();
        $server = Server::factory()->create();

        $this->actingAs($user)->get(route('servers.index'))->assertForbidden();
        $this->actingAs($user)->get(route('servers.data', serversPage()))->assertForbidden();
        $this->actingAs($user)->post(route('servers.store'), serverForm())->assertForbidden();
        $this->actingAs($user)->put(route('servers.update', $server), serverForm())->assertForbidden();
        $this->actingAs($user)->delete(route('servers.destroy', $server))->assertForbidden();

        expect(Server::query()->count())->toBe(1);
    });

    it('sends guests to the sign-in page', function (): void {
        $this->get(route('servers.index'))->assertRedirect(route('login'));
    });

    it('shows the Serveurs menu item only to the people who may use it', function (): void {
        $this->actingAs($this->admin)->get('/')
            ->assertInertia(fn (Assert $page) => $page->where('auth.can.manage_servers', true));

        $this->actingAs(User::factory()->limitedToOwnDemos()->create())->get('/')
            ->assertInertia(fn (Assert $page) => $page->where('auth.can.manage_servers', false));
    });
});

describe('list', function (): void {
    it('shows the servers page', function (): void {
        $this->actingAs($this->admin)->get(route('servers.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('Servers/Index'));
    });

    it('sends every server, sorted by name, each deletable when nothing is installed', function (): void {
        Server::factory()->create(['name' => 'vps-ovh']);
        Server::factory()->create(['name' => 'vps-hostinger']);

        $this->actingAs($this->admin)->getJson(route('servers.data', serversPage()))
            ->assertOk()
            ->assertJsonPath('recordsTotal', 2)
            ->assertJsonPath('data.0.name', 'vps-hostinger')
            ->assertJsonPath('data.1.name', 'vps-ovh')
            ->assertJsonPath('data.0.can.delete', true);
    });

    it('searches the name, the address and the provider', function (): void {
        Server::factory()->for($this->ovh)->create(['name' => 'vps-ovh']);
        Server::factory()->for(HostingProvider::factory()->state(['name' => 'Hostinger']))->create(['name' => 'vps-two', 'host' => 'two.example.org']);

        $search = fn (string $words) => $this->actingAs($this->admin)
            ->getJson(route('servers.data', serversPage(['search' => $words])));

        $search('hostinger')->assertJsonPath('recordsFiltered', 1)->assertJsonPath('data.0.name', 'vps-two');
        $search('example.org')->assertJsonPath('recordsFiltered', 1)->assertJsonPath('data.0.name', 'vps-two');
        $search('ovh')->assertJsonPath('recordsFiltered', 1)->assertJsonPath('data.0.name', 'vps-ovh');
    });

    it('sends the servers of one provider', function (): void {
        Server::factory()->for($this->ovh)->create(['name' => 'vps-a']);
        Server::factory()->for($this->ovh)->create(['name' => 'vps-b']);
        Server::factory()->for(HostingProvider::factory())->create(['name' => 'vps-c']);

        $this->actingAs($this->admin)
            ->getJson(route('servers.data', ['draw' => 1, 'start' => 0, 'length' => 25, 'hosting_provider_id' => $this->ovh->id]))
            ->assertOk()
            ->assertJsonPath('recordsTotal', 2)
            ->assertJsonPath('data.0.name', 'vps-a')
            ->assertJsonPath('data.1.name', 'vps-b');
    });

    it('refuses an unknown provider', function (): void {
        $this->actingAs($this->admin)->getJson(route('servers.data', serversPage(['hosting_provider_id' => 999])))
            ->assertJsonValidationErrors('hosting_provider_id');
    });

    it('sorts on the provider name', function (): void {
        Server::factory()->for(HostingProvider::factory()->state(['name' => 'Zeta']))->create(['name' => 'vps-a']);
        Server::factory()->for(HostingProvider::factory()->state(['name' => 'Alpha']))->create(['name' => 'vps-b']);

        $this->actingAs($this->admin)
            ->getJson(route('servers.data', serversPage(['order' => [['column' => 'provider', 'dir' => 'asc']]])))
            ->assertOk()
            ->assertJsonPath('data.0.hosting_provider.name', 'Alpha')
            ->assertJsonPath('data.1.hosting_provider.name', 'Zeta');
    });
});

describe('providers offered', function (): void {
    it('offers every provider, by name', function (): void {
        $hostinger = HostingProvider::factory()->create(['name' => 'Hostinger']);

        $this->actingAs($this->admin)->get(route('servers.create'))
            ->assertInertia(fn (Assert $page) => $page
                ->has('providers', 2)
                ->where('providers.0', ['value' => $hostinger->id, 'label' => 'Hostinger'])
                ->where('providers.1', ['value' => $this->ovh->id, 'label' => 'OVH']));
    });

    it('refuses a provider that does not exist', function (): void {
        $this->actingAs($this->admin)->post(route('servers.store'), serverForm(['hosting_provider_id' => 999999]))
            ->assertSessionHasErrors('hosting_provider_id');
    });
});

describe('create', function (): void {
    it('records the server', function (): void {
        $this->actingAs($this->admin)->post(route('servers.store'), serverForm())
            ->assertRedirect(route('servers.index'))
            ->assertInertiaFlash('success', 'Le serveur vps-ovh est enregistré.');

        $server = Server::query()->sole();

        expect($server->name)->toBe('vps-ovh')
            ->and($server->hostingProvider->is($this->ovh))->toBeTrue()
            ->and($server->hosts_demos)->toBeTrue()
            ->and($server->hosts_staging)->toBeFalse()
            ->and($server->hosts_production)->toBeTrue()
            ->and($server->comment)->toBeNull();
    });

    it('keeps the comment, without surrounding spaces, and shows it in the edit form', function (): void {
        $this->actingAs($this->admin)->post(route('servers.store'), serverForm(['comment' => "  Prod LudoGeek.\nSecours de Hostinger.  "]))
            ->assertSessionHasNoErrors();

        $server = Server::query()->sole();
        expect($server->comment)->toBe("Prod LudoGeek.\nSecours de Hostinger.");

        $this->actingAs($this->admin)->get(route('servers.edit', $server))
            ->assertInertia(fn (Assert $page) => $page->where('server.comment', "Prod LudoGeek.\nSecours de Hostinger."));

        $this->actingAs($this->admin)->put(route('servers.update', $server), serverForm(['comment' => '']))
            ->assertSessionHasNoErrors();
        expect($server->refresh()->comment)->toBeNull();
    });

    it('keeps only the type and the key from a line of ssh-keyscan', function (): void {
        $this->actingAs($this->admin)->post(route('servers.store'), serverForm([
            'ssh_host_key' => "vps-ovh.example.com ssh-ed25519 AAAAC3NzaC1lZDI1NTE5AAAAIKey+/= root@vps\n",
            'host' => 'VPS-OVH.Example.com',
        ]))->assertSessionHasNoErrors();

        expect(Server::query()->sole())
            ->ssh_host_key->toBe('ssh-ed25519 AAAAC3NzaC1lZDI1NTE5AAAAIKey+/=')
            ->host->toBe('vps-ovh.example.com');
    });

    it('keeps the name as typed, without surrounding spaces', function (): void {
        $this->actingAs($this->admin)->post(route('servers.store'), serverForm(['name' => ' VPS OVH n°1 (démos) ']))
            ->assertSessionHasNoErrors();

        expect(Server::query()->sole()->name)->toBe('VPS OVH n°1 (démos)');
    });

    it('refuses an invalid form', function (array $fields, string $field): void {
        $this->actingAs($this->admin)->post(route('servers.store'), serverForm($fields))
            ->assertSessionHasErrors($field);

        expect(Server::query()->count())->toBe(0);
    })->with([
        'no name' => [['name' => ''], 'name'],
        'name too long' => [['name' => str_repeat('a', 64)], 'name'],
        'address with a path' => [['host' => 'https://vps.example.com/'], 'host'],
        'address without a domain' => [['host' => 'localhost'], 'host'],
        'unknown provider' => [['hosting_provider_id' => 999], 'hosting_provider_id'],
        'no key' => [['ssh_host_key' => ''], 'ssh_host_key'],
        'private key' => [['ssh_host_key' => '-----BEGIN OPENSSH PRIVATE KEY-----'], 'ssh_host_key'],
        'unknown key type' => [['ssh_host_key' => 'ssh-dss AAAAB3NzaC1kc3M='], 'ssh_host_key'],
        'comment too long' => [['comment' => str_repeat('a', 5001)], 'comment'],
    ]);

    it('accepts an IP address', function (): void {
        $this->actingAs($this->admin)->post(route('servers.store'), serverForm(['host' => '203.0.113.10']))
            ->assertSessionHasNoErrors();
    });

    it('refuses a name or an address already taken', function (): void {
        Server::factory()->create(['name' => 'vps-ovh', 'host' => 'vps-ovh.example.com']);

        $this->actingAs($this->admin)->post(route('servers.store'), serverForm())
            ->assertSessionHasErrors(['name', 'host']);
    });
});

describe('edit', function (): void {
    it('shows the form with the server', function (): void {
        $server = Server::factory()->create();

        $this->actingAs($this->admin)->get(route('servers.edit', $server))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Servers/Edit')
                ->where('server.name', $server->name)
                ->has('providers', 2));
    });

    it('saves the changes, keeping its own name and address', function (): void {
        $server = Server::factory()->create(['name' => 'vps-ovh', 'host' => 'vps-ovh.example.com', 'hosts_demos' => true]);

        $this->actingAs($this->admin)->put(route('servers.update', $server), serverForm(['hosts_demos' => false]))
            ->assertRedirect(route('servers.index'))
            ->assertSessionHasNoErrors();

        expect($server->refresh()->hosts_demos)->toBeFalse()
            ->and($server->hosts_production)->toBeTrue();
    });

    it('refuses the name of another server', function (): void {
        Server::factory()->create(['name' => 'vps-hostinger']);
        $server = Server::factory()->create(['name' => 'vps-ovh']);

        $this->actingAs($this->admin)->put(route('servers.update', $server), serverForm(['name' => 'vps-hostinger']))
            ->assertSessionHasErrors('name');
    });
});

describe('standby server', function (): void {
    it('offers every other server, and saves the one chosen', function (): void {
        $standby = Server::factory()->create(['name' => 'vps-hostinger']);
        $server = Server::factory()->create(['name' => 'vps-ovh', 'host' => 'vps-ovh.example.com']);

        $this->actingAs($this->admin)->get(route('servers.edit', $server))
            ->assertInertia(fn (Assert $page) => $page
                ->where('server.standby_server_id', null)
                ->where('standbyServers', [['value' => $standby->id, 'label' => 'vps-hostinger']]));

        $this->actingAs($this->admin)->put(route('servers.update', $server), serverForm(['standby_server_id' => $standby->id]))
            ->assertSessionHasNoErrors();

        expect($server->refresh()->standbyServer?->is($standby))->toBeTrue();

        $this->actingAs($this->admin)->put(route('servers.update', $server), serverForm(['standby_server_id' => null]))
            ->assertSessionHasNoErrors();

        expect($server->refresh()->standby_server_id)->toBeNull();
    });

    it('refuses the server itself and an unknown one', function (): void {
        $server = Server::factory()->create(['name' => 'vps-ovh', 'host' => 'vps-ovh.example.com']);

        $this->actingAs($this->admin)->put(route('servers.update', $server), serverForm(['standby_server_id' => $server->id]))
            ->assertSessionHasErrors('standby_server_id');
        $this->actingAs($this->admin)->put(route('servers.update', $server), serverForm(['standby_server_id' => 999]))
            ->assertSessionHasErrors('standby_server_id');
    });

    it('is forgotten when that server is deleted', function (): void {
        $standby = Server::factory()->create();
        $server = Server::factory()->create(['standby_server_id' => $standby->id]);

        $standby->delete();

        expect($server->refresh()->standby_server_id)->toBeNull();
    });
});
