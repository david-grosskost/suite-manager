<?php

namespace App\Jobs;

use App\Actions\GitHub\SyncRepositorySettings;
use App\Support\GitHub\GitHubFailure;
use App\Support\GitHub\RepositorySyncReport;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

/**
 * The synchronisation asked for from the « Dépôts GitHub » page: a few
 * requests per repository, too long to wait for in the page. Its result goes
 * to the report the page reads.
 */
final class SyncRepositorySettingsInBackground implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 600;

    public function handle(SyncRepositorySettings $syncSettings, RepositorySyncReport $report): void
    {
        $report->start();
        $report->finish($syncSettings->handle());
    }

    /**
     * Stopped before going through the repositories (no key, GitHub down…).
     */
    public function failed(?Throwable $exception): void
    {
        app(RepositorySyncReport::class)->fail(
            $exception === null ? __('repositories.errors.unknown') : GitHubFailure::reason($exception),
        );
    }
}
