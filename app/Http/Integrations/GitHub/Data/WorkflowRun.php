<?php

namespace App\Http\Integrations\GitHub\Data;

use Carbon\CarbonImmutable;

/**
 * One execution of a workflow.
 *
 * status: queued, in_progress, completed (or waiting, pending, requested);
 * conclusion, once completed: success, failure, cancelled, skipped…
 */
final readonly class WorkflowRun
{
    public function __construct(
        public int $id,
        public string $name,
        public string $status,
        public ?string $conclusion,
        public string $htmlUrl,
        public CarbonImmutable $createdAt,
    ) {}

    public function isCompleted(): bool
    {
        return $this->status === 'completed';
    }

    public function succeeded(): bool
    {
        return $this->conclusion === 'success';
    }
}
