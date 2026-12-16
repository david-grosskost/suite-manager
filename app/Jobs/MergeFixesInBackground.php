<?php

namespace App\Jobs;

use App\Actions\GitHub\MergeFixes;
use Illuminate\Contracts\Cache\Repository as Cache;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * The check asked for from the « Fusions automatiques » page. While it runs,
 * a flag in the cache lets the page wait for its decisions.
 */
final class MergeFixesInBackground implements ShouldQueue
{
    use Queueable;

    public const string RUNNING_KEY = 'github.merge-fixes.running';

    /**
     * The flag goes away by itself if the worker dies.
     */
    public const int RUNNING_SECONDS = 600;

    public int $tries = 1;

    public int $timeout = 600;

    public function handle(MergeFixes $mergeFixes, Cache $cache): void
    {
        try {
            $mergeFixes->handle();
        } finally {
            $cache->forget(self::RUNNING_KEY);
        }
    }
}
