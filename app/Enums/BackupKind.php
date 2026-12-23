<?php

namespace App\Enums;

/**
 * A backup of a whole server, kept on it, or the standby copy of one
 * production, kept on another server.
 */
enum BackupKind: string
{
    case Backup = 'backup';
    case Standby = 'standby';
}
