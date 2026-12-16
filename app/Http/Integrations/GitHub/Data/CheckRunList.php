<?php

namespace App\Http\Integrations\GitHub\Data;

/**
 * The checks of a commit, and how many GitHub counts in all.
 */
final readonly class CheckRunList
{
    /**
     * @param  list<CheckRun>  $checkRuns
     */
    public function __construct(
        public int $total,
        public array $checkRuns,
    ) {}
}
