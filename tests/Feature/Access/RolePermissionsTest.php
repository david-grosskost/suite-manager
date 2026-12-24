<?php

use App\Enums\PermissionName;
use App\Enums\RoleName;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;

/*
 * What each role may do, as chosen by David (docs/utilisateurs.md, « Les droits »).
 * The administrators have every permission: they are not written here.
 */

const ROLE_PERMISSIONS = [
    'demos.view-all' => ['support', 'salesperson', 'consultant'],
    'demos.create' => ['support', 'salesperson'],
    'demos.update' => ['support', 'salesperson'],
    'demos.extensions' => ['support', 'salesperson'],
    'demos.delete' => ['support', 'salesperson'],
    'demos.mailbox' => ['support', 'salesperson'],
    'demos.open-database' => ['support'],
    'clients.view' => ['support', 'salesperson', 'consultant'],
    'clients.create' => ['support', 'salesperson'],
    'clients.deploy' => ['support'],
    'clients.staging-refresh' => ['support'],
    'clients.extensions' => ['support'],
    'clients.mail' => ['support'],
    'clients.standby' => ['support'],
    'clients.move' => ['support'],
    'clients.scan' => ['support'],
    'local-install' => ['support'],
    'monitoring.view' => ['support', 'consultant'],
];

it('gives each role the permissions chosen for it, and a new one to the administrators only', function (RoleName $role): void {
    $user = User::factory()->withRole($role)->create();

    foreach (PermissionName::cases() as $permission) {
        // Not in the table: added since, for the administrators until someone chooses.
        $chosen = ROLE_PERMISSIONS[$permission->value] ?? [];

        expect($user->hasPermission($permission))
            ->toBe($role === RoleName::Administrator || in_array($role->value, $chosen, true), "{$role->value}: {$permission->value}");
    }
})->with(RoleName::cases());

it('takes the permissions in excess away from the existing accounts', function (): void {
    // As in production, where Laratrust keeps the permissions in the cache.
    config(['laratrust.cache.enabled' => true]);
    $consultant = User::factory()->withRole(RoleName::Consultant)->create();
    $consultant->roles()->sole()->givePermissions([PermissionName::DeleteDemos, PermissionName::ManageUsers]);
    expect(User::query()->findOrFail($consultant->id)->hasPermission(PermissionName::ManageUsers))->toBeTrue();

    $this->seed(RolesAndPermissionsSeeder::class);

    $consultant = User::query()->findOrFail($consultant->id);
    expect($consultant->hasPermission([PermissionName::DeleteDemos, PermissionName::ManageUsers]))->toBeFalse()
        ->and($consultant->hasPermission(PermissionName::ViewClients))->toBeTrue()
        ->and($consultant->role())->toBe(RoleName::Consultant);
});
