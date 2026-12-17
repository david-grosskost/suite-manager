<?php

namespace Database\Factories;

use App\Enums\ClientStep;
use App\Models\Client;
use App\Models\Server;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Client>
 */
class ClientFactory extends Factory
{
    /**
     * Atelier Martin, at its first step.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => 'Atelier Martin',
            'slug' => 'atelier-martin',
            'repository' => 'suitecrm-client-atelier-martin',
            'demo_id' => null,
            'production_server_id' => Server::factory()->state(['hosts_production' => true]),
            'staging_server_id' => Server::factory()->state(['hosts_staging' => true]),
            'step' => ClientStep::Repository,
            'steps' => null,
            'failure' => null,
            'user_id' => User::factory(),
        ];
    }
}
