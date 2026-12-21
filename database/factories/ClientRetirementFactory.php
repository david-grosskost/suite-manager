<?php

namespace Database\Factories;

use App\Enums\ClientRetirementState;
use App\Enums\ClientRetirementStep;
use App\Models\ClientRetirement;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ClientRetirement>
 */
class ClientRetirementFactory extends Factory
{
    /**
     * Define the model's default state: acme's retirement, at its first step.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'repository' => 'suitecrm-client-acme',
            'slug' => 'acme',
            'name' => 'Acme',
            'user_id' => User::factory(),
            'forget_backups' => true,
            'delete_repository' => true,
            'step' => ClientRetirementStep::Servers,
            'state' => ClientRetirementState::Running,
        ];
    }

    /**
     * Over: the client is gone.
     */
    public function done(): static
    {
        return $this->state(fn (): array => [
            'step' => ClientRetirementStep::Done,
            'state' => ClientRetirementState::Done,
            'servers_outcome' => ClientRetirement::SERVERS_DONE,
            'key_revoked_at' => now(),
            'image_outcome' => ClientRetirement::IMAGE_MANUAL,
            'repository_outcome' => ClientRetirement::REPOSITORY_DELETED,
            'finished_at' => now(),
        ]);
    }
}
