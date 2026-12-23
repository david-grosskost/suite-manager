<?php

namespace App\Support\Monitoring;

use App\Enums\BackupState;
use Carbon\CarbonInterface;

/**
 * The light of a client's nightly backup or of its standby copy: the latest
 * one, and what to say of it.
 */
final readonly class BackupLight
{
    public function __construct(
        public BackupState $state,
        /** The latest one, null: none known. */
        public ?CarbonInterface $takenAt = null,
        /** Where it is kept: the server's name, else its address. */
        public ?string $server = null,
        /** Why, when the light does not say it all. */
        public ?string $detail = null,
    ) {}
}
