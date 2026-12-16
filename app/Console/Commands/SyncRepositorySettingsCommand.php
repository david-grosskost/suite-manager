<?php

namespace App\Console\Commands;

use App\Actions\GitHub\SyncRepositorySettings;
use App\Support\GitHub\GitHubFailure;
use App\Support\GitHub\RepositorySyncReport;
use App\Support\GitHub\RepositorySyncResult;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Throwable;

/**
 * Gives every SuiteCRM repository the GitHub App's Client ID and key, so that
 * its release workflow acts as the App. Run every day by the scheduler, so
 * that a new client repository gets them by itself. --dry-run lists the
 * repositories and what would be done, without writing anything.
 */
#[Signature('github:sync-repository-settings {--dry-run : List the repositories and what would be done, without writing}')]
#[Description('Set the GitHub App settings (Client ID variable, key secret) in the SuiteCRM repositories')]
final class SyncRepositorySettingsCommand extends Command
{
    /**
     * Execute the console command.
     */
    public function handle(SyncRepositorySettings $syncSettings, RepositorySyncReport $report): int
    {
        $dryRun = $this->option('dry-run') === true;

        if (! $dryRun) {
            $report->start();
        }

        try {
            $results = $syncSettings->handle($dryRun);
        } catch (Throwable $exception) {
            $reason = GitHubFailure::reason($exception);

            if (! $dryRun) {
                $report->fail($reason);
            }

            $this->components->error($reason);

            return self::FAILURE;
        }

        if (! $dryRun) {
            $report->finish($results);
        }

        $this->table(
            [__('repositories.fields.repository'), __('repositories.fields.variable'), __('repositories.fields.secret'), __('repositories.fields.signon_key'), __('repositories.fields.result')],
            array_map(fn (RepositorySyncResult $result): array => [
                $result->repository,
                $result->variable?->label($dryRun) ?? '–',
                $result->secret?->label($dryRun) ?? '–',
                $result->signOnKeyLabel() ?? '–',
                $result->error ?? __($dryRun ? 'repositories.results.planned' : 'repositories.results.done'),
            ], $results),
        );

        $failures = count(array_filter($results, fn (RepositorySyncResult $result): bool => $result->failed()));

        $summary = __($dryRun ? 'repositories.command.dry_run_summary' : 'repositories.command.summary', [
            'count' => count($results),
            'failures' => $failures,
        ]);

        $failures === 0 ? $this->components->info($summary) : $this->components->warn($summary);

        if ($results !== [] && $results[0]->signOnKeyMissing) {
            $this->components->warn(__('repositories.command.signon_key_missing'));
        }

        return $failures === 0 ? self::SUCCESS : self::FAILURE;
    }
}
