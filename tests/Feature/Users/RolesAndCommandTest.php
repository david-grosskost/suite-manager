<?php

use App\Enums\PermissionName;
use App\Enums\RoleName;
use App\Models\Role;
use App\Models\User;
use App\Notifications\UserInvited;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Facades\Notification;

it('seeds every role with its permissions, again without duplicates', function (): void {
    $this->seed(RolesAndPermissionsSeeder::class);

    expect(Role::query()->count())->toBe(count(RoleName::cases()));

    $administrator = User::factory()->administrator()->create();
    $salesperson = User::factory()->salesperson()->create();

    expect($administrator->hasPermission(PermissionName::ManageUsers))->toBeTrue()
        ->and($salesperson->hasPermission(PermissionName::CreateDemos))->toBeTrue()
        ->and($salesperson->hasPermission(PermissionName::ViewAllDemos))->toBeFalse()
        ->and($salesperson->hasPermission(PermissionName::ManageUsers))->toBeFalse();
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
