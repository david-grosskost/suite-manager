<?php

namespace App\Support\Monitoring;

use Carbon\CarbonImmutable;
use Illuminate\Contracts\Cache\Repository as Cache;

/**
 * When Grafana was last read, and why the latest attempt failed, if it did.
 * Kept in the cache: lost, every light is « inconnu » until the next reading,
 * a minute later.
 */
final class MonitoringReading
{
    /** Beyond this age, what was read says nothing of the present. */
    public const int FRESH_MINUTES = 5;

    private const string READ_AT_KEY = 'monitoring.read_at';

    private const string FAILURE_KEY = 'monitoring.failure';

    public function __construct(private readonly Cache $cache) {}

    public function succeeded(): void
    {
        $this->cache->forever(self::READ_AT_KEY, CarbonImmutable::now()->toIso8601String());
        $this->cache->forget(self::FAILURE_KEY);
    }

    public function failed(string $reason): void
    {
        $this->cache->forever(self::FAILURE_KEY, $reason);
    }

    public function readAt(): ?CarbonImmutable
    {
        $value = $this->cache->get(self::READ_AT_KEY);

        return is_string($value) ? CarbonImmutable::parse($value) : null;
    }

    /**
     * Why the latest reading failed, null when it did not.
     */
    public function failure(): ?string
    {
        $value = $this->cache->get(self::FAILURE_KEY);

        return is_string($value) ? $value : null;
    }

    /**
     * Whether what is recorded still describes the present: Grafana answered
     * last time, and less than five minutes ago.
     */
    public function isCurrent(): bool
    {
        $readAt = $this->readAt();

        return $this->failure() === null
            && $readAt !== null
            && $readAt->greaterThanOrEqualTo(CarbonImmutable::now()->subMinutes(self::FRESH_MINUTES));
    }
}
