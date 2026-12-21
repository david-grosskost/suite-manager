<?php

namespace App\Support\Clients;

use Carbon\CarbonImmutable;
use Illuminate\Contracts\Cache\Repository as Cache;

/**
 * Where the refresh of the clients' snapshots stands: whether one runs (a
 * flag that goes away by itself if the worker dies), and when the last full
 * one ended. Kept in the cache: lost, the list says « jamais » and a refresh
 * starts; the servers then count the clients as unread (none is deleted).
 */
final class ClientRefresh
{
    public const string RUNNING_KEY = 'clients.refresh.running';

    public const string REFRESHED_AT_KEY = 'clients.refresh.refreshed_at';

    public const int RUNNING_SECONDS = 600;

    public function __construct(private readonly Cache $cache) {}

    /**
     * Raises the flag; false when a refresh already runs.
     */
    public function start(): bool
    {
        return $this->cache->add(self::RUNNING_KEY, true, self::RUNNING_SECONDS);
    }

    public function isRunning(): bool
    {
        return $this->cache->has(self::RUNNING_KEY);
    }

    /**
     * A full refresh ended: every client was read (or found unreadable).
     */
    public function finished(): void
    {
        $this->cache->forever(self::REFRESHED_AT_KEY, CarbonImmutable::now()->toIso8601String());
    }

    public function release(): void
    {
        $this->cache->forget(self::RUNNING_KEY);
    }

    /**
     * When the last full refresh ended, null when none is known.
     */
    public function refreshedAt(): ?CarbonImmutable
    {
        $value = $this->cache->get(self::REFRESHED_AT_KEY);

        return is_string($value) ? CarbonImmutable::parse($value) : null;
    }
}
