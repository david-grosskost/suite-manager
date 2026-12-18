<?php

namespace Database\Factories;

use App\Models\Extension;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Extension>
 */
class ExtensionFactory extends Factory
{
    /**
     * Define the model's default state: an active extension, offered.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $slug = fake()->unique()->lexify('ext-??????');

        return [
            'slug' => $slug,
            'name' => ucfirst(str_replace('-', ' ', $slug)),
            'description' => fake()->sentence(),
            'package' => "example/suitecrm-ext-{$slug}",
            'repository' => "suitecrm-ext-{$slug}",
            'requires' => [],
            'provided_by_core' => false,
            'is_default' => false,
            'active' => true,
        ];
    }

    /**
     * Ticked from the start in the demo form.
     */
    public function byDefault(): static
    {
        return $this->state(fn (array $attributes) => ['is_default' => true]);
    }

    /**
     * No longer offered.
     */
    public function inactive(): static
    {
        return $this->state(fn (array $attributes) => ['active' => false]);
    }
}
