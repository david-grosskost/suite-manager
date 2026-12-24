<?php

namespace App\Actions\Demos;

use App\Models\Demo;
use App\Models\User;
use App\Notifications\DemoExtensionsAdded;

/**
 * Tells the person who asked for extensions on a demo (its creator, if that
 * person is gone) that the run is over, by a push notification on their
 * browsers (queued). Nothing when that person is deactivated,
 * or may no longer open the demo.
 */
final class NotifyDemoExtensionsAdded
{
    public function handle(Demo $demo, bool $succeeded): void
    {
        $requester = $demo->extensions_requested_by === null
            ? null
            : User::query()->find($demo->extensions_requested_by);
        $requester ??= $demo->creator;

        if ($requester->deactivated_at !== null || $requester->cannot('view', $demo)) {
            return;
        }

        $requester->notify(new DemoExtensionsAdded($demo, $succeeded));
    }
}
