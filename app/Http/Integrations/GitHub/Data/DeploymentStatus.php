<?php

namespace App\Http\Integrations\GitHub\Data;

use Carbon\CarbonImmutable;

/**
 * One state of a deployment (waiting, queued, in_progress, success, failure,
 * inactive once a newer deployment succeeded…).
 */
final readonly class DeploymentStatus
{
    public function __construct(
        public string $state,
        public ?string $environmentUrl,
        public CarbonImmutable $createdAt,
    ) {}

    public function succeeded(): bool
    {
        return $this->state === 'success';
    }
}
