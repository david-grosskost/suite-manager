<?php

namespace App\Actions\Clients\Scan;

use App\Models\ClientScan;

/**
 * Keeps a client's latest scans, and its last valid result however old:
 * failures in a row never erase what is known of the image.
 */
final class PruneClientScans
{
    public const int KEPT = 10;

    public function handle(string $repository): void
    {
        $scans = ClientScan::query()->where('repository', $repository);

        $kept = [
            ...$scans->clone()->latest('id')->limit(self::KEPT)->pluck('id'),
            $scans->clone()->valid()->max('id'),
        ];

        $scans->whereNotIn('id', array_filter($kept))->delete();
    }
}
