<?php

namespace App\Support\GitHub;

use App\Http\Integrations\GitHub\Data\InstallationRepository;
use Carbon\CarbonImmutable;

/**
 * Where the GitHub settings of one repository stand, as the page shows them.
 */
final readonly class RepositorySettingsState
{
    public function __construct(
        public InstallationRepository $repository,
        public bool $variablePresent,
        public bool $variableUpToDate,
        public ?CarbonImmutable $secretUpdatedAt,
        public ?string $error = null,
    ) {}
}
