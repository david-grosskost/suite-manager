<?php

namespace App\Actions\Monitoring;

use App\Enums\BackupKind;
use App\Support\Clients\ClientRow;
use App\Support\Monitoring\ClientBackupsPage;

/**
 * The « Sauvegardes » tab of a client: the light of its nightly backup and of
 * its standby copy, and every date one can go back to.
 */
final class ReadClientBackups
{
    public function __construct(private readonly ReadBackups $readBackups) {}

    public function handle(ClientRow $row): ClientBackupsPage
    {
        $board = $this->readBackups->handle();
        $slug = $row->client->slug();
        $backups = $board->datesOf($slug, BackupKind::Backup);
        $copies = $board->datesOf($slug, BackupKind::Standby);

        return new ClientBackupsPage(
            board: $board,
            lights: $board->client($row),
            backups: $backups,
            copies: $copies,
            inProduction: $row->client->deployedVersion !== null || $backups->isNotEmpty() || $copies->isNotEmpty(),
            plan: $board->plan($row),
        );
    }
}
