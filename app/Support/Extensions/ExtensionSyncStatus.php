<?php

namespace App\Support\Extensions;

use Carbon\CarbonImmutable;
use Illuminate\Contracts\Cache\Repository as Cache;

/**
 * The last synchronisation of the extensions (page, command or scheduler),
 * kept in the cache shared by the app, queue and scheduler containers, so
 * that the Extensions page can show it.
 */
final readonly class ExtensionSyncStatus
{
    public const string CACHE_KEY = 'extensions.last-sync';

    /**
     * A synchronisation still "running" after this long has died with its worker.
     */
    public const int STALE_AFTER_MINUTES = 15;

    public function __construct(private Cache $cache) {}

    public function start(): void
    {
        $this->store('running', null);
    }

    public function finish(): void
    {
        $this->store('done', null);
    }

    public function fail(string $error): void
    {
        $this->store('failed', $error);
    }

    public function isRunning(): bool
    {
        $last = $this->last();

        return $last !== null
            && $last['status'] === 'running'
            && CarbonImmutable::parse($last['at'])->addMinutes(self::STALE_AFTER_MINUTES)->isFuture();
    }

    /**
     * @return array{status: string, at: string, error: string|null}|null
     */
    public function last(): ?array
    {
        $stored = $this->cache->get(self::CACHE_KEY);

        if (! is_array($stored) || ! is_string($stored['status'] ?? null) || ! is_string($stored['at'] ?? null)) {
            return null;
        }

        return [
            'status' => $stored['status'],
            'at' => $stored['at'],
            'error' => is_string($stored['error'] ?? null) ? $stored['error'] : null,
        ];
    }

    private function store(string $status, ?string $error): void
    {
        $this->cache->forever(self::CACHE_KEY, [
            'status' => $status,
            'at' => CarbonImmutable::now()->toIso8601String(),
            'error' => $error,
        ]);
    }
}
