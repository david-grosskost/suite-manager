<?php

use App\Models\Demo;
use App\Models\Server;
use Illuminate\Support\Facades\Schema;

/*
 * The migration that drops retired_at: a retired server with nothing on it is
 * deleted; one with something still recorded stops the migration.
 */

function retiredServersMigration(): object
{
    return require database_path('migrations/2026_12_20_090000_remove_retired_at_from_servers_table.php');
}

beforeEach(function (): void {
    // Back to the schema before the migration.
    retiredServersMigration()->down();
});

afterEach(function (): void {
    if (Schema::hasColumn('servers', 'retired_at')) {
        retiredServersMigration()->up();
    }
});

it('deletes the retired servers with nothing on them, keeps the others', function (): void {
    $kept = Server::factory()->create(['name' => 'vps-in-service']);
    $retired = Server::factory()->create(['name' => 'vps-old']);
    $retired->forceFill(['retired_at' => now()])->save();

    retiredServersMigration()->up();

    expect(Schema::hasColumn('servers', 'retired_at'))->toBeFalse()
        ->and(Server::query()->pluck('name')->all())->toBe(['vps-in-service'])
        ->and($kept->fresh())->not->toBeNull();
});

it('stops, naming the server, when a retired server still holds something', function (): void {
    $retired = Server::factory()->create(['name' => 'vps-old']);
    Demo::factory()->for($retired)->create();
    $retired->forceFill(['retired_at' => now()])->save();

    expect(fn () => retiredServersMigration()->up())
        ->toThrow(RuntimeException::class, 'The retired server « vps-old »');

    expect(Schema::hasColumn('servers', 'retired_at'))->toBeTrue()
        ->and($retired->fresh())->not->toBeNull();

    // The afterEach migrates again: free the server first.
    Demo::query()->delete();
});
