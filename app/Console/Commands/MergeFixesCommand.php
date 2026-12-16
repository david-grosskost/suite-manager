<?php

namespace App\Console\Commands;

use App\Actions\GitHub\MergeFixes;
use App\Enums\AutoMergeOutcome;
use App\Support\GitHub\GitHubFailure;
use App\Support\GitHub\PullRequestDecision;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Throwable;

/**
 * Merges, as the GitHub App, the Dependabot pull requests that only bring a
 * fix of the devkit or of an extension, once their checks have passed. Run
 * every 15 minutes by the scheduler in production. --dry-run says what would
 * be merged, without merging or recording anything.
 */
#[Signature('github:merge-fixes {--dry-run : Say what would be merged, without merging or recording}')]
#[Description('Merge the Dependabot fixes of the devkit and the extensions in the SuiteCRM repositories')]
final class MergeFixesCommand extends Command
{
    /**
     * Execute the console command.
     */
    public function handle(MergeFixes $mergeFixes): int
    {
        $dryRun = $this->option('dry-run') === true;

        try {
            $decisions = $mergeFixes->handle($dryRun);
        } catch (Throwable $exception) {
            $this->components->error(GitHubFailure::reason($exception));

            return self::FAILURE;
        }

        if ($decisions !== []) {
            $this->table(
                [__('auto_merge.fields.repository'), __('auto_merge.fields.pull_request'), __('auto_merge.fields.title'), __('auto_merge.fields.outcome'), __('auto_merge.fields.detail')],
                array_map(fn (PullRequestDecision $decision): array => [
                    $decision->repository,
                    $decision->number === 0 ? '–' : '#'.$decision->number,
                    $decision->title,
                    $decision->outcome->label(),
                    $decision->detail ?? '',
                ], $decisions),
            );
        }

        $merged = count(array_filter($decisions, fn (PullRequestDecision $decision): bool => $decision->outcome->isMerge()));
        $errors = count(array_filter($decisions, fn (PullRequestDecision $decision): bool => $decision->outcome === AutoMergeOutcome::Error));

        $this->components->info(__($dryRun ? 'auto_merge.command.dry_run_summary' : 'auto_merge.command.summary', [
            'count' => count($decisions),
            'merged' => $merged,
        ]));

        return $errors === 0 ? self::SUCCESS : self::FAILURE;
    }
}
