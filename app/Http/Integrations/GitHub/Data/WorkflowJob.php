<?php

namespace App\Http\Integrations\GitHub\Data;

/**
 * One job of a run, with its steps.
 */
final readonly class WorkflowJob
{
    /**
     * @param  list<WorkflowStep>  $steps
     */
    public function __construct(
        public int $id,
        public string $name,
        public string $status,
        public ?string $conclusion,
        public array $steps,
    ) {}
}
