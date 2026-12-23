<?php

namespace Database\Factories;

use App\Enums\ClientScanStatus;
use App\Models\ClientScan;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ClientScan>
 */
class ClientScanFactory extends Factory
{
    /**
     * Define the model's default state: acme's v1.0.0 being scanned, launched
     * by the scheduler.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $runId = fake()->unique()->numberBetween(1000, 999999);

        return [
            'repository' => 'suitecrm-client-acme',
            'version' => 'v1.0.0',
            'user_id' => null,
            'run_id' => $runId,
            'run_url' => "https://github.com/example/suitecrm-client-acme/actions/runs/{$runId}",
            'status' => ClientScanStatus::Running,
        ];
    }

    /**
     * Over without a usable report.
     */
    public function failed(): static
    {
        return $this->state(fn (): array => ['status' => ClientScanStatus::Failed, 'finished_at' => now()]);
    }
}
