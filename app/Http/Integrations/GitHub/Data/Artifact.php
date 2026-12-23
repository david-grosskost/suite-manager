<?php

namespace App\Http\Integrations\GitHub\Data;

/**
 * A file left by a run (a zip), for a limited time.
 */
final readonly class Artifact
{
    public function __construct(
        public int $id,
        public string $name,
        public int $size,
        public bool $expired,
    ) {}
}
