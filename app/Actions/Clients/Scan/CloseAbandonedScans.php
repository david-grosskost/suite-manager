<?php

namespace App\Actions\Clients\Scan;

use App\Enums\ClientScanStatus;
use App\Models\ClientScan;

/**
 * Gives up the scans nothing follows any more (the worker died before its
 * job ran, or the job was lost), which would refuse every other one.
 */
final class CloseAbandonedScans
{
    public function handle(): void
    {
        ClientScan::query()
            ->running()
            ->where('created_at', '<', now()->subHours(ClientScan::ABANDONED_AFTER_HOURS))
            ->update(['status' => ClientScanStatus::Lost, 'finished_at' => now()]);
    }
}
