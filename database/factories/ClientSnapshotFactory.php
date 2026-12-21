<?php

namespace Database\Factories;

use App\Models\ClientSnapshot;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ClientSnapshot>
 */
class ClientSnapshotFactory extends Factory
{
    /**
     * Define the model's default state: a production deployed with v1.0.0,
     * which is also the latest release, and no staging.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $slug = fake()->unique()->lexify('client-????');

        return [
            'repository' => "suitecrm-client-{$slug}",
            'html_url' => "https://github.com/example/suitecrm-client-{$slug}",
            'name' => null,
            'app_host' => "{$slug}.example.com",
            'deploy_host' => null,
            'deploy_addresses' => [],
            'staging_deploy_host' => null,
            'staging_deploy_addresses' => [],
            'deployed_version' => 'v1.0.0',
            'deployed_at' => now()->subDays(3),
            'environment_url' => "https://{$slug}.example.com",
            'latest_release' => 'v1.0.0',
            'released_at' => now()->subDays(4),
            'error' => null,
        ];
    }
}
