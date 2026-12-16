<?php

namespace App\Actions\GitHub;

use App\Models\AutoMergeDecision;
use Illuminate\Database\Eloquent\Collection;

/**
 * The latest decisions of the automatic merge, newest first.
 */
final class ListMergeDecisions
{
    public const int LIMIT = 50;

    /**
     * @return Collection<int, AutoMergeDecision>
     */
    public function handle(): Collection
    {
        return AutoMergeDecision::query()
            ->latest('created_at')
            ->latest('id')
            ->limit(self::LIMIT)
            ->get();
    }
}
