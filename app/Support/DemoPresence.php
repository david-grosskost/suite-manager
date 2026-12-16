<?php

namespace App\Support;

use App\Enums\DemoStatus;

/**
 * What one check found at a demo's address, and where the demo stands after it.
 */
final readonly class DemoPresence
{
    /**
     * @param  string|null  $miss  why nothing answered (demos.presence.miss.*), null when something did
     */
    public function __construct(
        public string $demo,
        public ?string $miss,
        public int $missedChecks,
        public DemoStatus $before,
        public DemoStatus $after,
    ) {}

    public function answered(): bool
    {
        return $this->miss === null;
    }

    public function changed(): bool
    {
        return $this->before !== $this->after;
    }
}
