<?php

namespace App\Actions\Users;

use App\Models\User;

/**
 * Takes away a user's access without deleting the account, so the history of
 * who created what stays. Signed-in sessions end at their next request.
 */
final class DeactivateUser
{
    /**
     * Deactivate the account.
     */
    public function handle(User $user): void
    {
        if (! $user->isActive()) {
            return;
        }

        $user->forceFill(['deactivated_at' => now()])->save();
    }
}
