<?php

namespace App\Support;

/**
 * Passwords as SuiteCRM stores them: the bcrypt of their md5. The md5 is
 * SuiteCRM's own format, not a protection: bcrypt does the work.
 */
final class SuiteCrmPassword
{
    public static function hash(string $password): string
    {
        return password_hash(md5($password), PASSWORD_BCRYPT);
    }
}
