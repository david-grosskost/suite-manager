<?php

namespace Database\Factories;

use App\Models\HostingProvider;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<HostingProvider>
 */
class HostingProviderFactory extends Factory
{
    /**
     * Define the model's default state: an active provider.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->unique()->company(),
        ];
    }

    /**
     * A provider no longer offered.
     */
    public function deactivated(): static
    {
        return $this->state(fn (array $attributes) => [
            'deactivated_at' => now(),
        ]);
    }
}
