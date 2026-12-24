<?php

namespace App\Actions\Demos;

use App\Enums\DemoStatus;
use App\Models\Demo;
use App\Notifications\DemoFinished;

/**
 * Tells the person who created a demo that its creation is over, ready or
 * failed, by a push notification on their browsers (queued). Nothing when the
 * creator is deactivated, or may no longer open the demo.
 */
final class NotifyDemoFinished
{
    public function handle(Demo $demo): void
    {
        $creator = $demo->creator;

        if ($creator->deactivated_at !== null || $creator->cannot('view', $demo)) {
            return;
        }

        if (! in_array($demo->status, [DemoStatus::Ready, DemoStatus::Failed], true)) {
            return;
        }

        $creator->notify(new DemoFinished($demo));
    }
}
