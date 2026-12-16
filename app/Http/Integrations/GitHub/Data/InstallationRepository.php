<?php

namespace App\Http\Integrations\GitHub\Data;

/**
 * A repository the GitHub App's installation can reach.
 */
final readonly class InstallationRepository
{
    public function __construct(
        public Repository $repository,
        public bool $archived,
        public string $htmlUrl,
    ) {}
}
