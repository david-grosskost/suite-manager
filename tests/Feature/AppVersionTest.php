<?php

use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

it('reads the released version in release-please\'s manifest, none before the first release', function (): void {
    $manifest = json_decode((string) file_get_contents(base_path('.release-please-manifest.json')), true);

    expect($manifest)->toBeArray()->toHaveKey('.')
        ->and(config('app.version'))->toBe($manifest['.'] === '0.0.0' ? null : $manifest['.']);
});

it('gives the version to every page, for the right of the footer', function (?string $version): void {
    config(['app.version' => $version]);

    $this->actingAs(User::factory()->salesperson()->create())->get(route('home'))
        ->assertInertia(fn (Assert $page) => $page->where('version', $version));
})->with(['0.3.1', null]);
