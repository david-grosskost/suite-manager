<?php

namespace App\Actions\GitHub;

use App\Enums\AutoMergeOutcome;
use App\Http\Integrations\GitHub\Data\CheckRun;
use App\Http\Integrations\GitHub\Data\CheckRunList;
use App\Http\Integrations\GitHub\Data\Repository;
use App\Http\Integrations\GitHub\GitHubConnector;
use App\Http\Integrations\GitHub\Requests\ListCheckRuns;

/**
 * Whether every check of a commit has finished with success, before an
 * automatic merge (MergeFixes, a client's initialization).
 */
final class ReadCommitChecks
{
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

        $running = array_filter($checks->checkRuns, fn (CheckRun $run): bool => $run->status !== 'completed');

        if ($running !== []) {
            return [AutoMergeOutcome::ChecksPending, implode(', ', array_map(fn (CheckRun $run): string => $run->name, $running))];
        }

        $failed = array_filter($checks->checkRuns, fn (CheckRun $run): bool => ! $run->succeeded());

        if ($failed !== []) {
            return [AutoMergeOutcome::ChecksFailed, implode(', ', array_map(fn (CheckRun $run): string => "{$run->name} ({$run->conclusion})", $failed))];
        }

        return null;
    }
}
