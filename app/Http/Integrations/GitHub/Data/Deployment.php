<?php

namespace App\Http\Integrations\GitHub\Data;

use Carbon\CarbonImmutable;

/**
 * A deployment GitHub recorded for an environment (a job of deploy.yml or
 * promote.yml declaring it): what was deployed (ref: a tag, or a branch).
 */
final readonly class Deployment
{
    public function __construct(
        public int $id,
        public string $ref,
        public CarbonImmutable $createdAt,
    ) {}
}
