<?php

namespace App\Support;

use RuntimeException;

/**
 * Names turned into identifiers with the same rule as the platform (deploy.yml
 * of the devkit, user.php of the core): "L'Épicerie" gives "l-epicerie".
 * Str::slug() drops the apostrophe instead, so it cannot be used here.
 */
final class KebabCase
{
    public static function from(string $name): string
    {
        $ascii = transliterator_transliterate('Any-Latin; Latin-ASCII', $name);

        if ($ascii === false) {
            throw new RuntimeException('The name cannot be converted to ASCII.');
        }

        return trim((string) preg_replace('/[^a-z0-9]+/', '-', strtolower($ascii)), '-');
    }
}
