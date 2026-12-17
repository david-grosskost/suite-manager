<?php

namespace Database\Factories;

use App\Enums\ClientAction;
use App\Enums\ClientRunStatus;
use App\Models\ClientRun;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ClientRun>
 */
class ClientRunFactory extends Factory
{
    /**
     * Define the model's default state: a deployment of acme's staging, running.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'repository' => 'suitecrm-client-acme',
            'action' => ClientAction::Deploy,
            'environment' => 'staging',
            'ref' => 'v0.2.0',
            'inputs' => ['environment' => 'staging'],
            'user_id' => User::factory(),
            'run_id' => fake()->unique()->numberBetween(1000, 999999),
            'run_url' => 'https://github.com/example/suitecrm-client-acme/actions/runs/1',
            'status' => ClientRunStatus::InProgress,
        ];
    }

    /**
     * Finished with a success.
     */
    public function succeeded(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => ClientRunStatus::Success,
            'finished_at' => now(),
        ]);
    }
}
