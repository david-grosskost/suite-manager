<?php

namespace App\Http\Controllers;

use App\Actions\GitHub\ReadRepositorySettings;
use App\Actions\GitHub\SyncRepositorySettings;
use App\Http\Resources\RepositorySettingsResource;
use App\Http\Resources\RepositorySyncResultResource;
use App\Jobs\SyncRepositorySettingsInBackground;
use App\Support\GitHub\GitHubFailure;
use App\Support\GitHub\RepositorySyncReport;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;
use Throwable;

/**
 * The GitHub settings of the SuiteCRM repositories, for people with the
 * repositories.manage permission (administrators).
 */
final class RepositorySettingsController extends Controller
{
    /**
     * The repositories and their settings (read from GitHub after the page is
     * shown: a few requests per repository), with the last synchronisation.
     */
    public function index(ReadRepositorySettings $readSettings, RepositorySyncReport $report): Response
    {
        return Inertia::render('Repositories/Index', [
            'variable' => SyncRepositorySettings::VARIABLE,
            'secret' => SyncRepositorySettings::SECRET,
            'signonVariable' => SyncRepositorySettings::SIGNON_VARIABLE,
            'lastSync' => fn (): ?array => $this->lastSync($report),
            'repositories' => Inertia::defer(function () use ($readSettings): array {
                try {
                    return ['items' => RepositorySettingsResource::collection($readSettings->handle()), 'error' => null];
                } catch (Throwable $exception) {
                    return ['items' => [], 'error' => __('repositories.index.load_error', ['reason' => GitHubFailure::reason($exception)])];
                }
            }),
        ]);
    }

    /**
     * Queue a synchronisation: its result shows on the page.
     */
    public function sync(RepositorySyncReport $report): RedirectResponse
    {
        if ($report->isRunning()) {
            Inertia::flash('error', __('repositories.flash.already_running'));

            return to_route('repositories.index');
        }

        $report->start();
        SyncRepositorySettingsInBackground::dispatch();

        Inertia::flash('success', __('repositories.flash.queued'));

        return to_route('repositories.index');
    }

    /**
     * @return array{status: string, running: bool, started_at: string, finished_at: string|null, error: string|null, failures: int, results: mixed}|null
     */
    private function lastSync(RepositorySyncReport $report): ?array
    {
        $last = $report->last();

        if ($last === null) {
            return null;
        }

        return [
            'status' => $last['status'],
            'running' => $report->isRunning(),
            'started_at' => $last['started_at'],
            'finished_at' => $last['finished_at'],
            'error' => $last['error'],
            'failures' => count(array_filter($last['results'], fn ($result): bool => $result->failed())),
            'results' => RepositorySyncResultResource::collection($last['results']),
        ];
    }
}
