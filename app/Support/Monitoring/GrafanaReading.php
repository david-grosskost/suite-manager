<?php

namespace App\Support\Monitoring;

use Carbon\CarbonImmutable;
use Illuminate\Contracts\Cache\Repository as Cache;

/**
 * When something was last read in Grafana, and why the latest attempt failed,
 * if it did. Kept in the cache: lost, every light is « inconnu » until the next
 * reading.
 */
abstract class GrafanaReading
{
    public function __construct(private readonly Cache $cache) {}

    /**
     * Its name in the cache.
     */
    abstract protected function key(): string;

    /**
     * Beyond this age, what was read says nothing of the present.
     */
    abstract protected function freshMinutes(): int;

    public function succeeded(): void
    {
        $this->cache->forever("{$this->key()}.read_at", CarbonImmutable::now()->toIso8601String());
        $this->cache->forget("{$this->key()}.failure");
    }

    public function failed(string $reason): void
    {
        $this->cache->forever("{$this->key()}.failure", $reason);
    }

    public function readAt(): ?CarbonImmutable
    {
        $value = $this->cache->get("{$this->key()}.read_at");

        return is_string($value) ? CarbonImmutable::parse($value) : null;
    }

    /**
     * Why the latest reading failed, null when it did not.
     */
    public function failure(): ?string
    {
        $value = $this->cache->get("{$this->key()}.failure");

        return is_string($value) ? $value : null;
    }

    /**
     * Whether what is recorded still describes the present: Grafana answered
     * last time, and recently enough.
     */
    public function isCurrent(): bool
    {
        $readAt = $this->readAt();

        return $this->failure() === null
            && $readAt !== null
            && $readAt->greaterThanOrEqualTo(CarbonImmutable::now()->subMinutes($this->freshMinutes()));
    }
}
