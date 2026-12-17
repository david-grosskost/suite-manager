<?php

namespace App\Http\Integrations\GitHub\Data;

use Carbon\CarbonImmutable;

/**
 * A published release of a repository (release-please: tag vX.Y.Z).
 */
final readonly class Release
{
    public function __construct(
        public string $tag,
        public CarbonImmutable $publishedAt,
        /** Its page on GitHub, with the release notes. */
        public string $htmlUrl = '',
    ) {}
}
