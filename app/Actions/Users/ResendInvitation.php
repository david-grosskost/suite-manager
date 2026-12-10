<?php

namespace App\Actions\Users;

use App\Models\User;
use App\Notifications\UserInvited;

/**
 * Sends a new invitation link to a person who has not chosen a password yet
 * (the first link expired or the e-mail was lost).
 */
final class ResendInvitation
{
    /**
     * Send the invitation again.
     */
    public function handle(User $user): void
    {
        $user->notify(new UserInvited);
    }
}
