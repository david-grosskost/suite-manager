<?php

namespace App\Support\Monitoring;

use App\Models\BackupSnapshot;
use Illuminate\Support\Collection;

/**
 * What the « Sauvegardes » tab of a client shows.
 */
final readonly class ClientBackupsPage
{
    /**
     * @param  Collection<int, BackupSnapshot>  $backups  the latest first
     * @param  Collection<int, BackupSnapshot>  $copies  the latest first
     */
    public function __construct(
        public BackupBoard $board,
        public ClientBackups $lights,
        public Collection $backups,
        public Collection $copies,
        /** False: nothing to back up yet. */
        public bool $inProduction,
    ) {}
}
