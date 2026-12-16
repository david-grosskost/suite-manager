<?php

namespace App\Enums;

/**
 * What the automatic merge decided about a Dependabot pull request.
 */
enum AutoMergeOutcome: string
{
    case Merged = 'merged';
    /** Dry run: every condition holds, nothing was merged. */
    case WouldMerge = 'would_merge';
    case OtherFiles = 'other_files';
    case OtherPackage = 'other_package';
    case NotAPatch = 'not_a_patch';
    case VersionsUnclear = 'versions_unclear';
    case NotClean = 'not_clean';
    case ChecksPending = 'checks_pending';
    case ChecksFailed = 'checks_failed';
    case MergeRefused = 'merge_refused';
    case Error = 'error';

    public function label(): string
    {
        return __('auto_merge.outcomes.'.$this->value);
    }

    public function isMerge(): bool
    {
        return $this === self::Merged || $this === self::WouldMerge;
    }
}
