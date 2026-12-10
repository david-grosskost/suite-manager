<?php

namespace App\Actions\Users;

use App\Models\User;

/**
 * The invited person chooses their password: the account can now sign in,
 * and the invitation link no longer works.
 */
final class AcceptInvitation
{
    /**
     * Set the password chosen from the invitation link.
     */
    public function handle(User $user, string $password): void
    {
        $user->forceFill([
            'password' => $password,
            'email_verified_at' => now(),
        ])->save();
    }
}
