<?php

namespace App\Models;

use App\Enums\BackupKind;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * A backup or a copy still kept: a date one can go back to. One line per
 * production a backup holds (RefreshBackups).
 *
 * @property int $id
 * @property BackupKind $kind
 * @property string $server the full address of the server that made it
 * @property string|null $kept_on that of the server that keeps the copy
 * @property string $snapshot restic's short ID
 * @property string|null $type nightly, pre-deploy… (a backup)
 * @property string|null $client the client's slug
 * @property Carbon $taken_at
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
#[Fillable(['kind', 'server', 'kept_on', 'snapshot', 'type', 'client', 'taken_at'])]
class BackupSnapshot extends Model
{
    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['kind' => BackupKind::class, 'taken_at' => 'datetime'];
    }
}
