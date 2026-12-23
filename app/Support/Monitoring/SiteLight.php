<?php

namespace App\Support\Monitoring;

use App\Enums\BackupState;
use App\Enums\MonitoringState;
use App\Models\MonitoredSite;

/**
 * The light of a client's production, or of an address watched besides, and
 * its latest measures (null: none).
 */
final readonly class SiteLight
{
    public function __construct(
        public MonitoringState $state,
        /** The client's name, else its slug, else the address. */
        public string $name,
        /** The slug of a client the suite-manager knows, null otherwise. */
        public ?string $clientSlug = null,
        public ?MonitoredSite $measures = null,
        /** The more serious light of its backups, null when not asked or not a client. */
        public ?BackupState $backup = null,
    ) {}

    public function withBackup(BackupState $backup): self
    {
        return new self($this->state, $this->name, $this->clientSlug, $this->measures, $backup);
    }
}
