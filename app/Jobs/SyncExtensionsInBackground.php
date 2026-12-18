<?php

namespace App\Jobs;

use App\Actions\Extensions\SyncExtensions;
use App\Support\Extensions\ExtensionSyncStatus;
use App\Support\GitHub\GitHubFailure;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

/**
 * « Synchroniser maintenant » of the Extensions page: a few requests per
 * repository, too long to wait for in the page.
 */
final class SyncExtensionsInBackground implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 600;

    public function handle(SyncExtensions $syncExtensions, ExtensionSyncStatus $status): void
    {
        $status->start();
        $syncExtensions->handle();
        $status->finish();
    }

    /**
     * Stopped on the way (GitHub down, no repository…): nothing more is changed.
     */
    public function failed(?Throwable $exception): void
    {
        app(ExtensionSyncStatus::class)->fail(
            $exception === null ? __('repositories.errors.unknown') : GitHubFailure::reason($exception),
        );
    }
}
