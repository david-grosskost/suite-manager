<?php

namespace App\Actions\Push;

use App\Models\User;

/**
 * A person turns push notifications off on one browser: only their own
 * subscription for it is deleted.
 */
final class UnsubscribeFromPush
{
    public function handle(User $user, string $endpoint): void
    {
        $user->deletePushSubscription($endpoint);
    }
}
