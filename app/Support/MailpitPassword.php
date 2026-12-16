<?php

namespace App\Support;

/**
 * The password of a demo's mailbox (Mailpit): easy to read out and to type,
 * such as "k7mp-x3rd-q9vt-h4cw". Only its bcrypt hash leaves the
 * suite-manager.
 */
final class MailpitPassword
{
    /**
     * Without the characters that look alike: 0 O o, 1 l I i.
     */
    private const string ALPHABET = 'abcdefghjkmnpqrstuvwxyz23456789';

    private const int GROUPS = 4;

    private const int GROUP_LENGTH = 4;

    public static function generate(): string
    {
        $groups = [];

        for ($group = 0; $group < self::GROUPS; $group++) {
            $characters = '';

            for ($position = 0; $position < self::GROUP_LENGTH; $position++) {
                $characters .= self::ALPHABET[random_int(0, strlen(self::ALPHABET) - 1)];
            }

            $groups[] = $characters;
        }

        return implode('-', $groups);
    }

    /**
     * What the workflow receives (mailpit_password_hash): bcrypt, $2y$.
     */
    public static function hash(#[\SensitiveParameter] string $password): string
    {
        return password_hash($password, PASSWORD_BCRYPT);
    }
}
