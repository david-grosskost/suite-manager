<?php

namespace Database\Seeders;

use App\Enums\RoleName;
use App\Models\User;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * Roles and hosting providers everywhere; in local, one account per role (password: "password").
     */
    public function run(): void
    {
        $this->call([RolesAndPermissionsSeeder::class, HostingProviderSeeder::class]);

        if (! app()->isLocal()) {
            return;
        }

        foreach (RoleName::cases() as $role) {
            if (User::query()->where('email', "{$role->value}@example.com")->exists()) {
                continue;
            }

            User::factory()->withRole($role)->create([
                'first_name' => 'Compte',
                'last_name' => $role->label(),
                'email' => "{$role->value}@example.com",
            ]);
        }
    }
}
