<?php

namespace Database\Factories;

use App\Enums\AlertSeverity;
use App\Models\MonitoringAlert;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<MonitoringAlert>
 */
class MonitoringAlertFactory extends Factory
{
    /**
     * Define the model's default state: a critical alert under way.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'fingerprint' => fake()->unique()->regexify('[0-9a-f]{16}'),
            'name' => 'Site injoignable',
            'severity' => AlertSeverity::Critical,
            'summary' => 'crm.example.com ne répond plus',
            'description' => 'ouvrir https://crm.example.com, puis lire les journaux.',
            'started_at' => now()->subMinutes(10),
        ];
    }

    public function warning(): static
    {
        return $this->state(fn (array $attributes) => ['severity' => AlertSeverity::Warning]);
    }
}
