<?php

namespace App\Actions\GitHub;

use App\Enums\AutoMergeOutcome;
use App\Http\Integrations\GitHub\Data\CheckRun;
use App\Http\Integrations\GitHub\Data\CheckRunList;
use App\Http\Integrations\GitHub\Data\Repository;
use App\Http\Integrations\GitHub\GitHubConnector;
use App\Http\Integrations\GitHub\Requests\ListCheckRuns;
use Carbon\CarbonImmutable;

/**
 * Whether every check of a commit has finished with success, before an
 * automatic merge (MergeFixes, a client's initialization).
 *
 * Only the latest run of each check counts, as for GitHub's own rule: opening
 * a release pull request starts the CI twice on the same commit, and the
 * second run cancels the first, whose cancelled checks stay listed.
 */
final class ReadCommitChecks
{
    /**
     * Seconds during which a cancelled check is waited for: the run that
     * cancelled it lists its own checks a few seconds later.
     */
    public const int REPLACEMENT_DELAY = 120;

    public function __construct(private readonly GitHubConnector $github) {}

    /**
     * Null when every check of the commit has finished with success; otherwise
     * why not (none yet, still running, or failed, cancelled, skipped…).
     *
     * @return array{0: AutoMergeOutcome, 1: string}|null
     */
    public function handle(Repository $repository, string $sha): ?array
    {
        /** @var CheckRunList $checks */
        $checks = $this->github->send(new ListCheckRuns($repository, $sha))->dto();

        if ($checks->checkRuns === [] || $checks->total !== count($checks->checkRuns)) {
            return [AutoMergeOutcome::ChecksPending, __('auto_merge.no_checks')];
        }

        $latest = $this->latest($checks->checkRuns);
        $running = array_filter($latest, fn (CheckRun $run): bool => $run->status !== 'completed' || $this->isBeingReplaced($run));

        if ($running !== []) {
            return [AutoMergeOutcome::ChecksPending, implode(', ', array_map(fn (CheckRun $run): string => $run->name, $running))];
        }

        $failed = array_filter($latest, fn (CheckRun $run): bool => ! $run->succeeded());

        if ($failed !== []) {
            return [AutoMergeOutcome::ChecksFailed, implode(', ', array_map(fn (CheckRun $run): string => "{$run->name} ({$run->conclusion})", $failed))];
        }

        return null;
    }

    /**
     * The latest run of each check, by name.
     *
     * @param  list<CheckRun>  $checkRuns
     * @return array<string, CheckRun>
     */
    private function latest(array $checkRuns): array
    {
        $latest = [];

        foreach ($checkRuns as $run) {
            if (! isset($latest[$run->name]) || $run->id > $latest[$run->name]->id) {
                $latest[$run->name] = $run;
            }
        }

        return $latest;
    }

    private function isBeingReplaced(CheckRun $run): bool
    {
        return $run->conclusion === 'cancelled'
            && $run->completedAt?->isAfter(CarbonImmutable::now()->subSeconds(self::REPLACEMENT_DELAY)) === true;
    }
}
