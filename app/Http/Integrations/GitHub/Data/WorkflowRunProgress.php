<?php

namespace App\Http\Integrations\GitHub\Data;

/**
 * A run and where each of its jobs stands.
 */
final readonly class WorkflowRunProgress
{
    /**
     * @param  list<WorkflowJob>  $jobs
     */
    public function __construct(
        public WorkflowRun $run,
        public array $jobs,
    ) {}
}
