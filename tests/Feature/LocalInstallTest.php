<?php

use App\Enums\DemoStatus;
use App\Enums\PermissionName;
use App\Enums\RoleName;
use App\Http\Integrations\GitHub\Auth\GitHubCredentials;
use App\Models\ClientSnapshot;
use App\Models\Demo;
use App\Models\Server;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;
use Saloon\Http\Faking\MockClient;
use Tests\Fakes\FakeGitHubCredentials;

/*
 * « Installer en local »: the command shown to copy a client's production, or
 * a demo, to one's computer. Nothing is launched by the suite-manager.
 */

beforeEach(function (): void {
    $this->app->instance(GitHubCredentials::class, new FakeGitHubCredentials);
    config(['services.github.owner' => 'example', 'demos.repository' => 'suitecrm-core']);
    // Nothing is asked from GitHub to show the command.
    MockClient::global([]);
});

afterEach(fn () => MockClient::destroyGlobal());

describe('a client', function (): void {
    beforeEach(function (): void {
        ClientSnapshot::factory()->create([
            'repository' => 'suitecrm-client-acme',
            'html_url' => 'https://github.com/example/suitecrm-client-acme',
            'deployed_version' => 'v1.4.2',
        ]);
    });

    it('gives the command on the production\'s version to everyone with local-install', function (): void {
        $this->actingAs(User::factory()->withPermissions(PermissionName::ViewClients, PermissionName::LocalInstall)->create())
            ->get(route('clients.show', 'acme'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('can.local_install', true)
                ->where('localInstall', [
                    'repository' => 'example/suitecrm-client-acme',
                    'version' => 'v1.4.2',
                    'command' => 'mkdir -p "${SUITECRM_PROJECTS:-$HOME/projects}" && cd "${SUITECRM_PROJECTS:-$HOME/projects}"'
                        .' && { [ -d suitecrm-client-acme/.git ] || gh repo clone example/suitecrm-client-acme; }'
                        .' && cd suitecrm-client-acme && git fetch --tags && git checkout v1.4.2'
                        .' && make app@install DATA=prod',
                    'uninstall' => 'cd "${SUITECRM_PROJECTS:-$HOME/projects}/suitecrm-client-acme" && make app@uninstall',
                ]));
    });

    it('stays on main when the production\'s version is unknown or odd', function (?string $version): void {
        ClientSnapshot::query()->update(['deployed_version' => $version]);

        $this->actingAs(User::factory()->administrator()->create())
            ->get(route('clients.show', 'acme'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('localInstall.version', null)
                ->where('localInstall.command', fn (string $command): bool => str_contains($command, '&& git checkout main && git pull --ff-only && make app@install DATA=prod')
                    && ($version === null || ! str_contains($command, $version))));
    })->with(['none' => null, 'a branch' => 'main; rm -rf ~', 'not a version' => 'release-candidate']);

    it('is hidden without the permission', function (): void {
        $this->actingAs(User::factory()->withPermissions(PermissionName::ViewClients)->create())
            ->get(route('clients.show', 'acme'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('can.local_install', false)
                ->where('localInstall', null));
    });

    it('is given to the administrators and the support', function (): void {
        foreach (RoleName::cases() as $role) {
            expect(in_array(PermissionName::LocalInstall, $role->permissions(), true))
                ->toBe(in_array($role, [RoleName::Administrator, RoleName::Support], true));
        }
    });
});

describe('a demo', function (): void {
    beforeEach(function (): void {
        $this->creator = User::factory()->withPermissions(PermissionName::ViewOwnDemos, PermissionName::LocalInstall)->create();
        $server = Server::factory()->create(['host' => 'vps-demo.example.com', 'ssh_host_key' => 'ssh-ed25519 AAAAC3demo+key/1=']);
        $this->demo = Demo::factory()->ready()->for($this->creator, 'creator')->for($server)->create(['slug' => 'atelier-martin']);
    });

    it('gives the command of the core with the demo and its server', function (): void {
        $this->actingAs($this->creator)->get(route('demos.show', $this->demo))->assertInertia(fn (Assert $page) => $page
            ->where('demo.can.local_install', true)
            ->where('localInstall.repository', 'example/suitecrm-core')
            ->where('localInstall.version', null)
            ->where('localInstall.command', 'mkdir -p "${SUITECRM_PROJECTS:-$HOME/projects}" && cd "${SUITECRM_PROJECTS:-$HOME/projects}"'
                .' && { [ -d suitecrm-core/.git ] || gh repo clone example/suitecrm-core; }'
                .' && cd suitecrm-core && git checkout main && git pull --ff-only'
                .' && make app@install DATA=demo DEMO=atelier-martin DEMO_HOST=vps-demo.example.com DEMO_HOST_KEY="ssh-ed25519 AAAAC3demo+key/1="')
            ->where('localInstall.uninstall', 'cd "${SUITECRM_PROJECTS:-$HOME/projects}/suitecrm-core" && make app@uninstall'));
    });

    it('is only for a ready demo', function (DemoStatus $status): void {
        $this->demo->update(['status' => $status]);

        $this->actingAs($this->creator)->get(route('demos.show', $this->demo))->assertInertia(fn (Assert $page) => $page
            ->where('demo.can.local_install', false)
            ->where('localInstall', null));
    })->with([DemoStatus::Creating, DemoStatus::Failed, DemoStatus::Configuring, DemoStatus::AddingExtensions, DemoStatus::Deleting, DemoStatus::Missing]);

    it('is hidden without the permission, or for a demo they do not see', function (): void {
        $this->actingAs(User::factory()->withPermissions(PermissionName::ViewAllDemos)->create())
            ->get(route('demos.show', $this->demo))
            ->assertInertia(fn (Assert $page) => $page->where('demo.can.local_install', false)->where('localInstall', null));

        $this->actingAs(User::factory()->withPermissions(PermissionName::ViewOwnDemos, PermissionName::LocalInstall)->create())
            ->get(route('demos.show', $this->demo))
            ->assertForbidden();
    });

    it('gives no command with a server key that could not go in a shell', function (): void {
        $this->demo->server->update(['ssh_host_key' => 'ssh-ed25519 AAAA"; rm -rf ~ #']);

        $this->actingAs($this->creator)->get(route('demos.show', $this->demo))->assertInertia(fn (Assert $page) => $page
            ->where('demo.can.local_install', true)
            ->where('localInstall', null));
    });
});
