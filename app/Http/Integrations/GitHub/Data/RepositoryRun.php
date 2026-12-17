<?php

namespace App\Http\Integrations\GitHub\Data;

use Carbon\CarbonImmutable;

/**
 * A run among a repository's latest ones: which workflow (its path), from
 * which branch or tag, and where it stands.
 */
final readonly class RepositoryRun
{
    public function __construct(
        public int $id,
        public string $path,
        public string $headBranch,
        public string $event,
        public string $status,
        public ?string $conclusion,
        public string $htmlUrl,
        public CarbonImmutable $createdAt,
    ) {}
}
