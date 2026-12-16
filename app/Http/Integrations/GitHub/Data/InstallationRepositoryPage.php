<?php

namespace App\Http\Integrations\GitHub\Data;

/**
 * One page of the repositories of the App's installation.
 */
final readonly class InstallationRepositoryPage
{
    /**
     * @param  int  $total  repositories over every page
     * @param  list<InstallationRepository>  $repositories
     */
    public function __construct(
        public int $total,
        public array $repositories,
    ) {}
}
