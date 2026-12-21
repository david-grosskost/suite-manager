<?php

namespace App\Http\Controllers;

use App\Actions\Push\SubscribeToPush;
use App\Actions\Push\UnsubscribeFromPush;
use App\Http\Requests\Push\SubscribeToPushRequest;
use App\Http\Requests\Push\UnsubscribeFromPushRequest;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * « Notifications » card of "Mon profil": push notifications on or off on the
 * browser in use. Called with useHttp: answers the number of browsers subscribed.
 */
final class PushSubscriptionController extends Controller
{
    public function store(SubscribeToPushRequest $request, SubscribeToPush $subscribe): JsonResponse
    {
        $user = $this->currentUser($request);

        $subscribe->handle(
            $user,
            $request->string('endpoint')->toString(),
            $request->string('keys.p256dh')->toString(),
            $request->string('keys.auth')->toString(),
            $request->filled('content_encoding') ? $request->string('content_encoding')->toString() : null,
        );

        return $this->answer($user, __('profile.push.flash.enabled'));
    }

    public function destroy(UnsubscribeFromPushRequest $request, UnsubscribeFromPush $unsubscribe): JsonResponse
    {
        $user = $this->currentUser($request);

        $unsubscribe->handle($user, $request->string('endpoint')->toString());

        return $this->answer($user, __('profile.push.flash.disabled'));
    }

    private function answer(User $user, string $message): JsonResponse
    {
        return response()->json([
            'message' => $message,
            'subscriptions' => $user->pushSubscriptions()->count(),
        ]);
    }

    /**
     * The signed-in user (the routes are behind the auth middleware).
     */
    private function currentUser(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);

        return $user;
    }
}
