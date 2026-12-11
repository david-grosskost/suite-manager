<?php

namespace App\Actions\Users;

use App\Models\User;

/**
 * A signed-in person chooses a new password (the current one was checked by
 * the form).
 */
final class ChangePassword
{
    /**
     * Save the new password (hashed by the model's cast).
     */
    public function handle(User $user, string $password): void
    {
        $user->forceFill(['password' => $password])->save();
    }
}
