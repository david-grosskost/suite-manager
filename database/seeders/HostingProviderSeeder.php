<?php

namespace Database\Seeders;

use App\Models\HostingProvider;
use Illuminate\Database\Seeder;

/**
 * The providers in use when the module was written, in every environment.
 * Administrators manage the list afterwards; running it again adds nothing.
 */
class HostingProviderSeeder extends Seeder
{
    /**
     * Seed OVH and Hostinger.
     */
    public function run(): void
    {
        foreach (['OVH', 'Hostinger'] as $name) {
            HostingProvider::query()->firstOrCreate(['name' => $name]);
        }
    }
}
