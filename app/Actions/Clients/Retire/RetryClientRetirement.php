<?php

namespace App\Actions\Clients\Retire;

use App\Jobs\RetireClient;
use App\Models\ClientRetirement;

/**
 * « Relancer »: a retirement stopped on a step starts again from it. A run
 * that failed is launched again; one that may still go on, or that
 * succeeded, is followed. What is done is never redone.
 */
final class RetryClientRetirement
{
    /**
     * False when it cannot be run again.
     */
    public function handle(ClientRetirement $retirement): bool
    {
        if (! $retirement->canRetry()) {
            return false;
        }

        $retirement->restart();
        RetireClient::dispatch($retirement);

        return true;
    }
}
