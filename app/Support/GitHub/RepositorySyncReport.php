<?php

namespace App\Support\GitHub;

use Carbon\CarbonImmutable;
use Illuminate\Contracts\Cache\Repository as Cache;

/**
 * The last synchronisation of the repositories' GitHub settings, launched from
 * the page, the command or the scheduler: kept in the cache (shared by the app,
 * queue and scheduler containers) so that the page can show it.
 */
final readonly class RepositorySyncReport
{
    public const string CACHE_KEY = 'github.repository-settings.last-sync';

    /**
     * A synchronisation still "running" after this long has died with its worker.
     */
    public const int STALE_AFTER_MINUTES = 15;

    public function __construct(private Cache $cache) {}

    public function start(): void
    {
        $this->cache->forever(self::CACHE_KEY, [
            'status' => 'running',
            'started_at' => CarbonImmutable::now()->toIso8601String(),
            'finished_at' => null,
            'error' => null,
            'results' => [],
        ]);
    }

    /**
     * @param  list<RepositorySyncResult>  $results
     */
    public function finish(array $results): void
    {
        $this->end('done', null, $results);
    }

    /**
     * The synchronisation stopped before going through the repositories.
     */
    public function fail(string $error): void
    {
        $this->end('failed', $error, []);
    }

    public function isRunning(): bool
    {
        $last = $this->last();

        return $last !== null
            && $last['status'] === 'running'
            && CarbonImmutable::parse($last['started_at'])->addMinutes(self::STALE_AFTER_MINUTES)->isFuture();
    }

    /**
     * @return array{status: string, started_at: string, finished_at: string|null, error: string|null, results: list<RepositorySyncResult>}|null
     */
    public function last(): ?array
    {
        $stored = $this->cache->get(self::CACHE_KEY);

        if (! is_array($stored) || ! is_string($stored['status'] ?? null) || ! is_string($stored['started_at'] ?? null)) {
            return null;
        }

        $results = is_array($stored['results'] ?? null) ? $stored['results'] : [];

        return [
            'status' => $stored['status'],
            'started_at' => $stored['started_at'],
            'finished_at' => is_string($stored['finished_at'] ?? null) ? $stored['finished_at'] : null,
            'error' => is_string($stored['error'] ?? null) ? $stored['error'] : null,
            'results' => array_values(array_map(
                fn (mixed $result): RepositorySyncResult => RepositorySyncResult::fromArray(is_array($result) ? $result : []),
                $results,
            )),
        ];
    }

    /**
     * @param  list<RepositorySyncResult>  $results
     */
    private function end(string $status, ?string $error, array $results): void
    {
        $this->cache->forever(self::CACHE_KEY, [
            'status' => $status,
            'started_at' => $this->last()['started_at'] ?? CarbonImmutable::now()->toIso8601String(),
            'finished_at' => CarbonImmutable::now()->toIso8601String(),
            'error' => $error,
            'results' => array_map(fn (RepositorySyncResult $result): array => $result->toArray(), $results),
        ]);
    }
}
