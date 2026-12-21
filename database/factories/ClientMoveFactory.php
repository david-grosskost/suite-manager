<?php

namespace Database\Factories;

use App\Enums\ClientMoveState;
use App\Enums\ClientMoveStep;
use App\Models\ClientMove;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ClientMove>
 */
class ClientMoveFactory extends Factory
{
    /**
     * Define the model's default state: acme's move, at its first step.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'repository' => 'suitecrm-client-acme',
            'user_id' => User::factory(),
            'production_server_id' => null,
            'staging_server_id' => null,
            'old_production_host' => 'old.example.com',
            'old_staging_host' => null,
            'production_slug' => 'acme',
            'step' => ClientMoveStep::Key,
            'state' => ClientMoveState::Running,
        ];
    }

    /**
     * Over: the production moved.
     */
    public function done(): static
    {
        return $this->state(fn (array $attributes) => [
            'step' => ClientMoveStep::Done,
            'state' => ClientMoveState::Done,
            'production_moved_at' => now(),
            'finished_at' => now(),
        ]);
    }
}
