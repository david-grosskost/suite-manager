<?php

namespace App\Support\GitHub;

use App\Enums\AutoMergeOutcome;

/**
 * What the automatic merge decided about one Dependabot pull request, or
 * about a repository it could not read (number 0).
 */
final readonly class PullRequestDecision
{
    public function __construct(
        public string $repository,
        public int $number,
        public string $title,
        public string $htmlUrl,
        public string $headSha,
        public AutoMergeOutcome $outcome,
        public ?string $detail = null,
    ) {}
}
