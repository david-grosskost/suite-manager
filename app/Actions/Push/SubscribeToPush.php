<?php

namespace App\Actions\Push;

use App\Models\User;
use NotificationChannels\WebPush\PushSubscription;

/**
 * A person allows push notifications on one browser: its subscription is kept
 * (taken over from whoever had that browser before).
 */
final class SubscribeToPush
{
    public function handle(User $user, string $endpoint, string $publicKey, string $authToken, ?string $contentEncoding): PushSubscription
    {
        return $user->updatePushSubscription($endpoint, $publicKey, $authToken, $contentEncoding);
    }
}
