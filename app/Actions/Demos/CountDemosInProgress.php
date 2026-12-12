<?php

namespace App\Actions\Demos;

use App\Enums\DemoStatus;
use App\Models\Demo;
use App\Models\User;

/**
 * How many of the demos a person sees are being created or deleted: the list
 * is shown again when this number changes.
 */
final class CountDemosInProgress
{
    public function handle(User $viewer): int
    {
        return Demo::query()
            ->visibleTo($viewer)
            ->whereIn('status', [DemoStatus::Creating, DemoStatus::Deleting])
            ->count();
    }
}
