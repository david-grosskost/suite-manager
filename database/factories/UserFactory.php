<?php

namespace Database\Factories;

use App\Enums\RoleName;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * @extends Factory<User>
 */
class UserFactory extends Factory
{
    /**
     * The current password being used by the factory.
     */
    protected static ?string $password;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'first_name' => fake()->firstName(),
            'last_name' => fake()->lastName(),
            'email' => fake()->unique()->safeEmail(),
            'email_verified_at' => now(),
            'password' => static::$password ??= Hash::make('password'),
            'remember_token' => Str::random(10),
        ];
    }

    /**
     * Indicate that the model's email address should be unverified.
     */
    public function unverified(): static
    {
        return $this->state(fn (array $attributes) => [
            'email_verified_at' => null,
        ]);
    }

    /**
     * Give the user a role (the roles must be seeded).
     */
    public function withRole(RoleName $role): static
    {
        return $this->afterCreating(fn (User $user) => $user->addRole($role));
    }

    /**
     * An administrator (manages users and servers).
     */
    public function administrator(): static
    {
        return $this->withRole(RoleName::Administrator);
    }

    /**
     * A salesperson (creates demos for prospects).
     */
    public function salesperson(): static
    {
        return $this->withRole(RoleName::Salesperson);
    }

    /**
     * Invited by an administrator, password not chosen yet.
     */
    public function invited(): static
    {
        return $this->state(fn (array $attributes) => [
            'email_verified_at' => null,
            'password' => null,
            'remember_token' => null,
        ]);
    }

    /**
     * Deactivated by an administrator.
     */
    public function deactivated(): static
    {
        return $this->state(fn (array $attributes) => [
            'deactivated_at' => now(),
        ]);
    }
}
