<?php

namespace App\Support;

/**
 * A version of the core as the suite-manager keeps it: 0.34.1, without the
 * leading v of its tag.
 */
final class CoreVersion
{
    /**
     * Null for a tag that is not a version (never sent to a workflow).
     */
    public static function fromTag(string $tag): ?string
    {
        return preg_match('/^v?(\d+\.\d+\.\d+)$/D', $tag, $matches) === 1 ? $matches[1] : null;
    }

    public static function isNewer(string $version, string $than): bool
    {
        return version_compare($version, $than, '>');
    }
}
