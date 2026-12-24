<?php

namespace App\Http\Integrations\GitHub\Data;

use Carbon\CarbonImmutable;

/**
 * One check of a commit (a job of the CI…).
 */
final readonly class CheckRun
{
    public function __construct(
        public string $name,
        public string $status,
        public ?string $conclusion,
        public int $id = 0,
        public ?CarbonImmutable $completedAt = null,
    ) {}

    public function succeeded(): bool
    {
        return $this->status === 'completed' && $this->conclusion === 'success';
    }
}
