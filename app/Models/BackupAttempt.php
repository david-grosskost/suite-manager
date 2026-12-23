<?php

namespace App\Models;

use App\Enums\BackupKind;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * The last time a server tried a type of backup, or the copy of a production
 * (RefreshBackups).
 *
 * @property int $id
 * @property BackupKind $kind
 * @property string $server
 * @property string|null $type nightly, pre-deploy… (a backup)
 * @property string|null $client the client's slug (a copy)
 * @property Carbon $attempted_at
 * @property bool $succeeded
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
#[Fillable(['kind', 'server', 'type', 'client', 'attempted_at', 'succeeded'])]
class BackupAttempt extends Model
{
    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['kind' => BackupKind::class, 'attempted_at' => 'datetime', 'succeeded' => 'boolean'];
    }
}
