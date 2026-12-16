<?php

use App\Enums\PermissionName;
use App\Enums\RoleName;
use App\Models\Role;
use App\Models\User;
use App\Notifications\UserInvited;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Database\Seeders\UserSeeder;
use Illuminate\Support\Facades\Notification;

it('seeds every role with its permissions, again without duplicates', function (): void {
    $this->seed(RolesAndPermissionsSeeder::class);

    expect(Role::query()->count())->toBe(count(RoleName::cases()));

    foreach (RoleName::cases() as $role) {
        expect(User::factory()->withRole($role)->create()->hasPermission($role->permissions(), requireAll: true))->toBeTrue();
    }
});

it('keeps the GitHub settings of the repositories to administrators', function (): void {
    foreach (RoleName::cases() as $role) {
        expect(User::factory()->withRole($role)->create()->hasPermission(PermissionName::ManageRepositories))
            ->toBe($role === RoleName::Administrator);
    }
});

it('removes the roles that no longer exist and keeps their accounts', function (): void {
    $user = User::factory()->create();
    $user->addRole(Role::query()->create(['name' => 'former-role']));

    $this->seed(RolesAndPermissionsSeeder::class);

    expect(Role::query()->where('name', 'former-role')->exists())->toBeFalse()
        ->and($user->fresh()?->role())->toBeNull();
});

it('seeds the accounts of the team, again without duplicates', function (): void {
    $this->seed(UserSeeder::class);
    $this->seed(UserSeeder::class);

    expect(User::query()->count())->toBe(7)
        ->and(User::query()->where('email', 'david.grosskost@example.com')->sole()->role())->toBe(RoleName::Administrator)
        ->and(User::query()->where('email', 'lyubka.kapias@example.com')->sole()->role())->toBe(RoleName::Consultant)
        ->and(User::query()->where('email', 'samira.kasem@example.com')->sole()->role())->toBe(RoleName::Support);
});

it('creates no account with a known password outside local', function (): void {
    $this->seed(DatabaseSeeder::class);

    expect(User::query()->count())->toBe(0);
});

it('invites the first administrator from the command line', function (): void {
    Notification::fake();

    $this->artisan('users:create-administrator', ['email' => 'Admin@Example.com', 'first_name' => 'Première', 'last_name' => 'Admin'])
        ->expectsOutputToContain('/invitation/')
        ->assertSuccessful();

    $user = User::query()->where('email', 'admin@example.com')->firstOrFail();
    expect($user->role())->toBe(RoleName::Administrator);
    Notification::assertSentTo($user, UserInvited::class);
});

it('refuses an address already used', function (): void {
    $user = User::factory()->create();

    $this->artisan('users:create-administrator', ['email' => $user->email, 'first_name' => 'Doublon', 'last_name' => 'Test'])
        ->assertFailed();
});
