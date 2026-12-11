<?php

namespace App\Actions\Users;

use App\Models\User;

/**
 * A person changes the name on their own account (e-mail address and role
 * stay with the administrators: UpdateUser).
 */
final class UpdateProfile
{
    /**
     * Save the first and last names.
     */
    public function handle(User $user, string $firstName, string $lastName): User
    {
        $user->update([
            'first_name' => $firstName,
            'last_name' => $lastName,
        ]);

        return $user;
    }
}
