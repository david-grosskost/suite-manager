<?php

namespace App\Actions\Users;

use App\Enums\UserStatus;
use App\Models\User;

/**
 * Number of users in each tab of the users list.
 */
final class CountUsersByStatus
{
    /**
     * @return array<value-of<UserStatus>, int>
     */
    public function handle(): array
    {
        $deactivated = User::query()->whereNotNull('deactivated_at')->count();

        return [
            UserStatus::Active->value => User::query()->count() - $deactivated,
            UserStatus::Deactivated->value => $deactivated,
        ];
    }
}
