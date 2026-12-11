<?php

namespace App\Http\Integrations\GitHub\Data;

/**
 * One step of a job, as named in the workflow file.
 */
final readonly class WorkflowStep
{
    public function __construct(
        public int $number,
        public string $name,
        public string $status,
        public ?string $conclusion,
    ) {}
}
