<?php

namespace App\Http\Integrations\GitHub\Data;

/**
 * The run GitHub created for a workflow dispatch.
 */
final readonly class DispatchedRun
{
    public function __construct(
        public int $id,
        public string $htmlUrl,
    ) {}
}
