<?php

namespace App\Policies;

use App\Enums\PermissionName;
use App\Models\User;

/**
 * Who may manage the accounts: people with the users.manage permission,
 * with a few limits on their own account.
 */
final class UserPolicy
{
    /**
     * See the list of users.
     */
    public function viewAny(User $actor): bool
    {
        return $actor->hasPermission(PermissionName::ManageUsers);
    }

    /**
     * Invite a new user.
     */
    public function create(User $actor): bool
    {
        return $actor->hasPermission(PermissionName::ManageUsers);
    }

    /**
     * Change a user's name, e-mail address or role.
     */
    public function update(User $actor, User $user): bool
    {
        return $actor->hasPermission(PermissionName::ManageUsers);
    }

    /**
     * Change a user's role: never one's own, so the last administrator
     * cannot lock everyone out.
     */
    public function changeRole(User $actor, User $user): bool
    {
        return $actor->hasPermission(PermissionName::ManageUsers) && $actor->isNot($user);
    }

    /**
     * Deactivate an account, never one's own.
     */
    public function deactivate(User $actor, User $user): bool
    {
        return $actor->hasPermission(PermissionName::ManageUsers)
            && $actor->isNot($user)
            && $user->isActive();
    }

    /**
     * Reactivate a deactivated account.
     */
    public function reactivate(User $actor, User $user): bool
    {
        return $actor->hasPermission(PermissionName::ManageUsers) && ! $user->isActive();
    }

    /**
     * Send the invitation again, while the person has not chosen a password.
     */
    public function resendInvitation(User $actor, User $user): bool
    {
        return $actor->hasPermission(PermissionName::ManageUsers)
            && $user->isActive()
            && $user->hasPendingInvitation();
    }
}
