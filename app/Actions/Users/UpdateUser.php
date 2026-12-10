<?php

namespace App\Actions\Users;

use App\Enums\RoleName;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * An administrator changes a user's name, e-mail address or role.
 */
final class UpdateUser
{
    /**
     * Save the changes; the user keeps exactly one role.
     */
    public function handle(User $user, string $name, string $email, RoleName $role): User
    {
        return DB::transaction(function () use ($user, $name, $email, $role): User {
            $user->update(['name' => $name, 'email' => $email]);
            $user->syncRoles([$role]);

            return $user;
        });
    }
}
