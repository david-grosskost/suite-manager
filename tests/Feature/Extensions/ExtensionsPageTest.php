<?php

use App\Enums\RoleName;
use App\Jobs\SyncExtensionsInBackground;
use App\Models\Demo;
use App\Models\Extension;
use App\Models\Server;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Inertia\Testing\AssertableInertia as Assert;

/*
 * Projets › Extensions, the extensions in the forms, and the demos'
 * extensions moved from a list to a table.
 */

beforeEach(function (): void {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->salesperson = User::factory()->withRole(RoleName::Salesperson)->create();
});

describe('page', function (): void {
    it('is open to every role and lists the extensions', function (): void {
        $this->actingAs($this->salesperson)->get(route('extensions.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Extensions/Index')
                ->where('auth.can.manage_extensions', true)
                ->where('lastSync', null));

        $this->actingAs($this->salesperson)
            ->getJson(route('extensions.data', ['draw' => 1, 'start' => 0, 'length' => 25, 'search' => 'siret']))
            ->assertOk()
            ->assertJsonPath('recordsTotal', 9)
            ->assertJsonPath('recordsFiltered', 2)
            ->assertJsonPath('data.0.slug', 'french-company-validation')
            ->assertJsonPath('data.0.requires', ['french-company-fields'])
            ->assertJsonPath('data.0.repository_url', 'https://github.com/david-grosskost/suitecrm-ext-french-company-validation');
    });

    it('is closed to people without a role', function (): void {
        $user = User::factory()->create();

        $this->actingAs($user)->get(route('extensions.index'))->assertForbidden();
        $this->actingAs($user)->patch(route('extensions.update', Extension::query()->first()), ['active' => false])->assertForbidden();
    });

    it('saves « par défaut » and « active », and answers with the saved row', function (): void {
        $extension = Extension::query()->where('slug', 'pwa')->sole();

        $this->actingAs($this->salesperson)
            ->patchJson(route('extensions.update', $extension), ['is_default' => true])
            ->assertOk()
            ->assertJsonPath('message', 'Préférence pour l’extension « Application mobile » enregistrée.')
            ->assertJsonPath('extension.is_default', true)
            ->assertJsonPath('extension.active', true);

        $this->actingAs($this->salesperson)
            ->patchJson(route('extensions.update', $extension), ['active' => false])
            ->assertJsonPath('extension.active', false);

        expect($extension->refresh()->is_default)->toBeTrue()
            ->and($extension->active)->toBeFalse();
    });

    it('no longer changes the name', function (): void {
        $extension = Extension::query()->where('slug', 'pwa')->sole();

        $this->actingAs($this->salesperson)->patchJson(route('extensions.update', $extension), ['name' => 'Autre nom'])->assertOk();

        expect($extension->refresh()->name)->toBe('Application mobile');
    });

    it('shows the core\'s extensions « par défaut », and does not let it be changed', function (): void {
        $locale = Extension::query()->where('slug', 'french-locale')->sole();

        $this->actingAs($this->salesperson)
            ->getJson(route('extensions.data', ['draw' => 1, 'start' => 0, 'length' => 25, 'search' => 'french-locale']))
            ->assertJsonPath('data.0.provided_by_core', true)
            ->assertJsonPath('data.0.is_default', true);

        $this->actingAs($this->salesperson)
            ->patchJson(route('extensions.update', $locale), ['is_default' => false])
            ->assertJsonValidationErrors('is_default');
    });

    it('queues a synchronisation, once at a time', function (): void {
        Queue::fake();

        $this->actingAs($this->salesperson)->post(route('extensions.sync'))->assertRedirect(route('extensions.index'));
        $this->actingAs($this->salesperson)->post(route('extensions.sync'));

        Queue::assertPushed(SyncExtensionsInBackground::class, 1);
        $this->get(route('extensions.index'))->assertInertia(fn (Assert $page) => $page->where('lastSync.running', true));
    });
});

describe('forms', function (): void {
    it('offers the active extensions of the demo form, those « par défaut » ticked', function (): void {
        Server::factory()->create(['hosts_demos' => true]);
        Extension::query()->where('slug', 'pwa')->update(['is_default' => true]);
        Extension::query()->where('slug', 'login-background')->update(['active' => false]);

        $this->actingAs($this->salesperson)->get(route('demos.create'))
            ->assertInertia(function (Assert $page): void {
                $extensions = collect($page->toArray()['props']['extensions']);

                expect($extensions->pluck('value')->all())->not->toContain('login-background', 'upstream-fixes', 'french-locale')
                    ->and($extensions->where('default', true)->pluck('value')->all())->toBe(['pwa'])
                    ->and($extensions->firstWhere('value', 'french-company-validation')['requires'])->toBe(['french-company-fields']);
            });
    });

    it('refuses an extension that is not offered', function (): void {
        Server::factory()->create(['hosts_demos' => true]);
        Extension::query()->where('slug', 'login-background')->update(['active' => false]);

        $this->actingAs($this->salesperson)->post(route('demos.store'), [
            'client_name' => 'Atelier', 'prospect_first_name' => 'Claire', 'prospect_last_name' => 'Martin',
            'prospect_email' => 'claire@example.com', 'server_id' => Server::query()->value('id'),
            'extensions' => ['login-background'],
        ])->assertSessionHasErrors('extensions.0');
    });

    it('adds the extensions the chosen ones need, before them, and not the core\'s', function (): void {
        Extension::factory()->create(['slug' => 'siret-search', 'requires' => ['french-company-validation', 'french-locale']]);

        expect(Extension::withRequirements(['pwa', 'siret-search', 'typed-by-hand']))
            ->toBe(['pwa', 'french-company-fields', 'french-company-validation', 'siret-search', 'typed-by-hand']);
    });
});

it('converts the extensions of the demos already recorded', function (): void {
    $migration = require database_path('migrations/2026_12_21_090100_move_demo_extensions_to_a_table.php');
    $demo = Demo::factory()->withExtensions(['pwa', 'custom-theme'])->create();

    $migration->down();
    expect(json_decode((string) DB::table('demos')->where('id', $demo->id)->value('extensions'), true))->toBe(['pwa', 'custom-theme']);

    DB::table('demos')->where('id', $demo->id)->update(['extensions' => json_encode(['french-company-validation', 'retired-extension'])]);
    $migration->up();

    expect($demo->fresh()?->extensions->pluck('slug')->all())->toBe(['french-company-validation', 'retired-extension'])
        ->and(Extension::query()->where('slug', 'retired-extension')->value('active'))->toBeFalse();
});
