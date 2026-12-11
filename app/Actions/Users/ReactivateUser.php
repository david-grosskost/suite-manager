<?php

namespace App\Actions\Users;

use App\Models\User;

/**
 * Gives a deactivated user their access back.
 */
final class ReactivateUser
{
    /**
     * Reactivate the account.
     */
    public function handle(User $user): void
    {
        $user->forceFill(['deactivated_at' => null])->save();
    }
}
