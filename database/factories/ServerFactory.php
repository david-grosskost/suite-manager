<?php

namespace Database\Factories;

use App\Enums\ServerProvider;
use App\Models\Server;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Server>
 */
class ServerFactory extends Factory
{
    /**
     * Define the model's default state: a server in service, hosting demos.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $name = 'vps-'.fake()->unique()->lexify('????');

        return [
            'name' => $name,
            'host' => "{$name}.example.com",
            'provider' => fake()->randomElement(ServerProvider::cases()),
            'ssh_host_key' => 'ssh-ed25519 '.base64_encode(random_bytes(51)),
            'hosts_demos' => true,
            'hosts_staging' => false,
            'hosts_production' => false,
        ];
    }

    /**
     * A server taken out of service.
     */
    public function retired(): static
    {
        return $this->state(fn (array $attributes) => [
            'retired_at' => now(),
        ]);
    }
}
