<?php

namespace App\Http\Controllers\Auth;

use App\Actions\Users\AcceptInvitation;
use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\AcceptInvitationRequest;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The page where an invited person chooses their password, reached from the
 * signed link of the invitation e-mail.
 */
final class InvitationController extends Controller
{
    /**
     * The password form, or an explanation when the link no longer works.
     */
    public function show(Request $request, User $user): Response
    {
        if (! $request->hasValidSignature() || ! $user->isActive() || ! $user->hasPendingInvitation()) {
            return Inertia::render('Auth/InvitationInvalid');
        }

        return Inertia::render('Auth/AcceptInvitation', [
            'name' => $user->first_name,
            'email' => $user->email,
            'submitUrl' => $request->fullUrl(),
        ]);
    }

    /**
     * Save the password and sign the person in.
     */
    public function store(AcceptInvitationRequest $request, User $user, AcceptInvitation $acceptInvitation): RedirectResponse
    {
        $acceptInvitation->handle($user, $request->string('password')->toString());

        Auth::login($user);
        $request->session()->regenerate();

        Inertia::flash('success', __('authentication.invitation.accepted'));

        return to_route('home');
    }
}
