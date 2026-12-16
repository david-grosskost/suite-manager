<?php

namespace App\Http\Integrations\GitHub\Data;

/**
 * One check of a commit (a job of the CI…).
 */
final readonly class CheckRun
{
    public function __construct(
        public string $name,
        public string $status,
        public ?string $conclusion,
    ) {}

    public function succeeded(): bool
    {
        return $this->status === 'completed' && $this->conclusion === 'success';
    }
}
