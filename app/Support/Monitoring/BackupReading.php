<?php

namespace App\Support\Monitoring;

use Carbon\CarbonImmutable;

/**
 * The reading of the backups and the standby copies, every five minutes.
 */
final class BackupReading extends GrafanaReading
{
    public const int FRESH_MINUTES = 15;

    public const int EVERY_MINUTES = 5;

    /**
     * Whether it is time to read again: every five minutes, and at the next
     * minute after a failure.
     */
    public function isDue(): bool
    {
        $readAt = $this->readAt();

        // Run every minute: a few seconds early rather than a minute late.
        return $this->failure() !== null
            || $readAt === null
            || $readAt->lessThanOrEqualTo(CarbonImmutable::now()->subMinutes(self::EVERY_MINUTES)->addSeconds(20));
    }

    protected function key(): string
    {
        return 'monitoring.backups';
    }

    protected function freshMinutes(): int
    {
        return self::FRESH_MINUTES;
    }
}
