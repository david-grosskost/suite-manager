<?php

use App\Models\User;

/*
 * Projets › Configuration: one page whose tabs are the « Dépôts GitHub » and
 * « Fusions automatiques » screens, with their former addresses redirected.
 */

it('opens the configuration on its first tab', function (): void {
    $this->actingAs(User::factory()->administrator()->create())
        ->get('/configuration')
        ->assertRedirect('/configuration/repositories');
});

it('lives under /configuration, one address per tab', function (): void {
    expect(route('repositories.index', absolute: false))->toBe('/configuration/repositories')
        ->and(route('auto-merge.index', absolute: false))->toBe('/configuration/auto-merge');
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

it('keeps the configuration to the people allowed to manage the repositories', function (): void {
    $this->actingAs(User::factory()->salesperson()->create())
        ->get('/configuration')
        ->assertForbidden();
});
