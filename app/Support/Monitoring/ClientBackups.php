<?php

namespace App\Support\Monitoring;

use App\Enums\BackupState;

/**
 * A client's production: its nightly backup, and its standby copy.
 */
final readonly class ClientBackups
{
    public function __construct(
        public string $slug,
        public BackupLight $nightly,
        public BackupLight $standby,
    ) {}

    public function worst(): BackupState
    {
        return $this->nightly->state->worst($this->standby->state);
    }
}
