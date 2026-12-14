<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * Roles and hosting providers everywhere; the team's accounts in local only.
     */
    public function run(): void
    {
        $this->call([RolesAndPermissionsSeeder::class, HostingProviderSeeder::class]);

        if (app()->isLocal()) {
            $this->call(UserSeeder::class);
        }
    }
}
