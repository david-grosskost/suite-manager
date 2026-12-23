<?php

namespace App\Support\Monitoring;

/**
 * The reading of the servers, the sites and the alerts, every minute.
 */
final class MonitoringReading extends GrafanaReading
{
    public const int FRESH_MINUTES = 5;

    protected function key(): string
    {
        return 'monitoring';
    }

    protected function freshMinutes(): int
    {
        return self::FRESH_MINUTES;
    }
}
