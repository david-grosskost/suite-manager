<?php

namespace Database\Seeders;

use App\Enums\PermissionName;
use App\Enums\RoleName;
use App\Models\Permission;
use App\Models\Role;
use Illuminate\Database\Seeder;

/**
 * Roles and permissions, in every environment (production included).
 * Safe to run again: it brings the database in line with the enums.
 */
class RolesAndPermissionsSeeder extends Seeder
{
    /**
     * Seed the roles and give each one its permissions.
     */
    public function run(): void
    {
        foreach (PermissionName::cases() as $permission) {
            Permission::query()->firstOrCreate(['name' => $permission->value]);
        }

        foreach (RoleName::cases() as $roleName) {
            $role = Role::query()->firstOrCreate(['name' => $roleName->value]);

            $role->syncPermissions($roleName->permissions());
        }

        // Roles that no longer exist: their accounts stay, without a role.
        Role::query()->whereNotIn('name', array_column(RoleName::cases(), 'value'))->delete();
    }
}
