<?php

namespace App\Actions\Users;

use App\Enums\RoleName;
use App\Models\User;
use App\Notifications\UserInvited;
use Illuminate\Support\Facades\DB;

/**
 * An administrator creates an account: the person receives an e-mail with
 * a link to choose their password.
 */
final class InviteUser
{
    /**
     * Create the account, give it its role and send the invitation.
     */
    public function handle(string $name, string $email, RoleName $role): User
    {
        $user = DB::transaction(function () use ($name, $email, $role): User {
            $user = User::query()->create(['name' => $name, 'email' => $email]);
            $user->addRole($role);

            return $user;
        });

        $user->notify(new UserInvited);

        return $user;
    }
}
