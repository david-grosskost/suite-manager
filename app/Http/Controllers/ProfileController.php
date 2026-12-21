<?php

namespace App\Http\Controllers;

use App\Actions\Users\ChangePassword;
use App\Actions\Users\UpdateProfile;
use App\Http\Requests\Profile\UpdatePasswordRequest;
use App\Http\Requests\Profile\UpdateProfileRequest;
use App\Http\Resources\UserResource;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * "Mon profil": every signed-in person, whatever their role, on their own account.
 */
final class ProfileController extends Controller
{
    /**
     * The profile page.
     */
    public function edit(Request $request): Response
    {
        $user = $this->currentUser($request);

        return Inertia::render('Profile/Edit', [
            'user' => UserResource::make($user),
            // Push notifications: off while the VAPID keys are not in the .env.
            'push' => [
                'public_key' => config('webpush.vapid.public_key') ?: null,
                'subscriptions' => $user->pushSubscriptions()->count(),
            ],
        ]);
    }

    /**
     * Save one's first and last names.
     */
    public function update(UpdateProfileRequest $request, UpdateProfile $updateProfile): RedirectResponse
    {
        $updateProfile->handle(
            $this->currentUser($request),
            $request->string('first_name')->trim()->toString(),
            $request->string('last_name')->trim()->toString(),
        );

        Inertia::flash('success', __('profile.flash.updated'));

        return to_route('profile.edit');
    }

    /**
     * Change one's password.
     */
    public function updatePassword(UpdatePasswordRequest $request, ChangePassword $changePassword): RedirectResponse
    {
        $changePassword->handle($this->currentUser($request), $request->string('password')->toString());

        Inertia::flash('success', __('profile.flash.password_updated'));

        return to_route('profile.edit');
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
