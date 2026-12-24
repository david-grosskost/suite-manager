<?php

namespace App\Actions\Demos;

use App\Models\Demo;
use App\Models\User;
use App\Notifications\DemoUpdated;

/**
 * Tells the person who asked for the update of a demo (its creator, if that
 * person is gone) that the run is over, by a push notification on their
 * browsers (queued). Nothing when that person is deactivated,
 * or may no longer open the demo.
 */
final class NotifyDemoUpdated
{
    public function handle(Demo $demo, bool $succeeded): void
    {
        $requester = $demo->update_requested_by === null
            ? null
            : User::query()->find($demo->update_requested_by);
        $requester ??= $demo->creator;

        if ($requester->deactivated_at !== null || $requester->cannot('view', $demo)) {
            return;
        }

        $requester->notify(new DemoUpdated($demo, $succeeded));
    }
}
