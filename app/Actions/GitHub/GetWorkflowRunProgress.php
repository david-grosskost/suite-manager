<?php

namespace App\Actions\GitHub;

use App\Http\Integrations\GitHub\Data\Repository;
use App\Http\Integrations\GitHub\Data\WorkflowJob;
use App\Http\Integrations\GitHub\Data\WorkflowRun;
use App\Http\Integrations\GitHub\Data\WorkflowRunProgress;
use App\Http\Integrations\GitHub\GitHubConnector;
use App\Http\Integrations\GitHub\Requests\GetWorkflowRun;
use App\Http\Integrations\GitHub\Requests\ListRunJobs;

/**
 * Reads where a run stands: its status and the steps of its jobs.
 */
final class GetWorkflowRunProgress
{
    public function __construct(private readonly GitHubConnector $github) {}

    public function handle(Repository $repository, int $runId): WorkflowRunProgress
    {
        /** @var WorkflowRun $run */
        $run = $this->github->send(new GetWorkflowRun($repository, $runId))->dto();

        /** @var list<WorkflowJob> $jobs */
        $jobs = $this->github->send(new ListRunJobs($repository, $runId))->dto();

        return new WorkflowRunProgress($run, $jobs);
    }
}
