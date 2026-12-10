<?php

namespace App\Actions\Users;

use App\Enums\RoleName;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * An administrator changes a user's first name, last name, e-mail address or role.
 */
final class UpdateUser
{
    /**
     * Save the changes; the user keeps exactly one role.
     */
    public function handle(User $user, string $firstName, string $lastName, string $email, RoleName $role): User
    {
        return DB::transaction(function () use ($user, $firstName, $lastName, $email, $role): User {
            $user->update([
                'first_name' => $firstName,
                'last_name' => $lastName,
                'email' => $email,
            ]);
            $user->syncRoles([$role]);

            return $user;
        });
    }
}
