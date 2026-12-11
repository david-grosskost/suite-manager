<?php

namespace App\Enums;

/**
 * The two tabs of the users list: accounts that may sign in (invitations
 * waiting included) and deactivated ones.
 */
enum UserStatus: string
{
    case Active = 'active';
    case Deactivated = 'deactivated';
}
