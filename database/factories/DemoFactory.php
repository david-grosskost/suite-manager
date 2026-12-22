<?php

namespace Database\Factories;

use App\Enums\DemoFailure;
use App\Enums\DemoStatus;
use App\Models\Demo;
use App\Models\Server;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Demo>
 */
class DemoFactory extends Factory
{
    /**
     * Define the model's default state: a demo being created.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $name = fake()->unique()->lexify('client-??????');

        return [
            'client_name' => $name,
            'slug' => $name,
            'server_id' => Server::factory(),
            'user_id' => User::factory(),
            'prospect_first_name' => 'Claire',
            'prospect_last_name' => 'Martin',
            'prospect_email' => 'claire@example.com',
            'demo_data' => false,
            'core_version' => '0.34.1',
            'status' => DemoStatus::Creating,
            'run_id' => 4242,
            'run_url' => 'https://github.com/example/suitecrm-core/actions/runs/4242',
            'launched_at' => now(),
        ];
    }

    /**
     * A demo with these extensions, in this order of installation.
     *
     * @param  list<string>  $slugs
     */
    public function withExtensions(array $slugs): static
    {
        return $this->afterCreating(fn (Demo $demo) => $demo->setExtensions($slugs));
    }

    /**
     * A demo whose creation failed.
     */
    public function failed(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => DemoStatus::Failed,
            'failure' => DemoFailure::Workflow,
        ]);
    }

    /**
     * A demo in use.
     */
    public function ready(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => DemoStatus::Ready,
        ]);
    }

    /**
     * A demo configured again (new password for the prospect).
     */
    public function configuring(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => DemoStatus::Configuring,
        ]);
    }

    /**
     * A demo whose address no longer answers: deleted elsewhere.
     */
    public function missing(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => DemoStatus::Missing,
            'missed_checks' => 3,
        ]);
    }

    /**
     * A demo being deleted.
     */
    public function deleting(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => DemoStatus::Deleting,
        ]);
    }
}
