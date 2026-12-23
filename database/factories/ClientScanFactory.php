<?php

namespace Database\Factories;

use App\Enums\ClientScanFailure;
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
        return $this->state(fn (): array => ['status' => ClientScanStatus::Failed, 'failure' => ClientScanFailure::Missing, 'finished_at' => now()]);
    }

    /**
     * Over, with these critical vulnerabilities (none: a clean image).
     */
    public function found(string ...$ids): static
    {
        return $this->state(fn (): array => [
            'status' => $ids === [] ? ClientScanStatus::Clean : ClientScanStatus::Critical,
            'critical_count' => count($ids),
            'report' => [
                'scanned_at' => now()->format('Y-m-d\\TH:i:s\\Z'),
                'os' => ['critical' => count($ids), 'high' => 43],
                'libraries' => ['critical' => 1, 'high' => 13],
                'critical' => array_map(fn (string $id): array => [
                    'id' => $id, 'package' => 'libssl3', 'installed' => '3.0.1', 'fixed' => '3.0.2', 'title' => 'openssl: a flaw',
                ], array_values($ids)),
            ],
            'finished_at' => now(),
        ]);
    }
}
