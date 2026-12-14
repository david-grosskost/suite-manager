<?php

namespace Database\Seeders;

use App\Enums\RoleName;
use App\Models\User;
use Illuminate\Database\Seeder;

/**
 * The team's accounts, for local use only: they all have the password
 * "password". Elsewhere, people are invited and choose their own.
 * Running it again adds nothing and changes no existing account.
 */
class UserSeeder extends Seeder
{
    /**
     * Seed the team's accounts.
     */
    public function run(): void
    {
        $accounts = [
            ['David', 'Grosskost', 'david.grosskost@example.com', RoleName::Administrator],
            ['Raul', 'Bethencourt', 'raul.bethencourt@example.com', RoleName::Administrator],
            ['Simon', 'Ait Sadi', 'simon.ait-sadi@example.com', RoleName::Administrator],
            ['Ludovic', 'Godbillot', 'ludovic.godbillot@example.com', RoleName::Salesperson],
            ['Olivier', 'Poirson', 'olivier.poirson@example.com', RoleName::Consultant],
            ['Lyubka', 'Kapias', 'lyubka.kapias@example.com', RoleName::Consultant],
            ['Samira', 'Kasem', 'samira.kasem@example.com', RoleName::Support],
        ];

        foreach ($accounts as [$firstName, $lastName, $email, $role]) {
            if (User::query()->where('email', $email)->exists()) {
                continue;
            }

            User::factory()->withRole($role)->create([
                'first_name' => $firstName,
                'last_name' => $lastName,
                'email' => $email,
            ]);
        }
    }
}
