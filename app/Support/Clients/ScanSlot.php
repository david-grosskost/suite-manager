<?php

namespace App\Support\Clients;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/**
 * A client's own hour of the week for its scan, always the same, from its
 * repository's name: the scans are spread over the week by themselves.
 */
final readonly class ScanSlot
{
    private const int HOURS_IN_A_WEEK = 168;

    /** Hours since Monday, 00:00 (UTC, the application's time). */
    public int $hour;

    public function __construct(string $repository)
    {
        $this->hour = (int) hexdec(substr(hash('sha256', $repository), 0, 8)) % self::HOURS_IN_A_WEEK;
    }

    /**
     * The last time the slot came: this week, or last week while this week's
     * is still ahead (so one missed on a Sunday is caught up on Monday).
     */
    public function lastPassed(CarbonImmutable $now): CarbonImmutable
    {
        $slot = $now->startOfWeek(CarbonInterface::MONDAY)->addHours($this->hour);

        return $slot->lessThanOrEqualTo($now) ? $slot : $slot->subWeek();
    }
}
