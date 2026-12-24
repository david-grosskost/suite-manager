<?php

use App\Enums\PermissionName;
use App\Models\User;

/*
 * Projets › Configuration: one page whose tabs are the « Dépôts GitHub »,
 * « Fusions automatiques » and « Compte commercial des démos » screens, with
 * their former addresses redirected.
 */

it('opens the configuration on its first tab', function (): void {
    $this->actingAs(User::factory()->administrator()->create())
        ->get('/configuration')
        ->assertRedirect('/configuration/repositories');
});

it('lives under /configuration, one address per tab', function (): void {
    expect(route('repositories.index', absolute: false))->toBe('/configuration/repositories')
        ->and(route('auto-merge.index', absolute: false))->toBe('/configuration/auto-merge')
        ->and(route('sales-account.edit', absolute: false))->toBe('/configuration/sales-account');
});

it('redirects the former addresses to their tab', function (string $from, string $to): void {
    $this->actingAs(User::factory()->administrator()->create())
        ->get($from)
        ->assertStatus(301)
        ->assertRedirect($to);
})->with([
    ['/repositories', '/configuration/repositories'],
    ['/auto-merge', '/configuration/auto-merge'],
]);

it('opens on the salesperson account for the people who may not manage the repositories', function (): void {
    $user = User::factory()->withPermissions(PermissionName::ManageSalesAccount)->create();

    $this->actingAs($user)->get('/configuration')->assertRedirect('/configuration/sales-account');
    $this->actingAs($user)->get('/configuration/repositories')->assertForbidden();
});

it('keeps the configuration to the people allowed to see one of its tabs', function (): void {
    $this->actingAs(User::factory()->withPermissions(PermissionName::ViewAllDemos)->create())
        ->get('/configuration')
        ->assertForbidden();
});
