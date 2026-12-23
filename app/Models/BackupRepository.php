<?php

namespace App\Models;

use App\Enums\BackupKind;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Where backups or copies are kept, as last published by the server that
 * makes them (RefreshBackups).
 *
 * @property int $id
 * @property BackupKind $kind
 * @property string $server the full address of the server that makes them
 * @property string|null $kept_on that of the server that keeps the copies
 * @property bool $current Grafana still had it at the last reading
 * @property Carbon|null $read_at when the server last read their list
 * @property int|null $size_bytes
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
#[Fillable(['kind', 'server', 'kept_on', 'current', 'read_at', 'size_bytes'])]
class BackupRepository extends Model
{
    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['kind' => BackupKind::class, 'current' => 'boolean', 'read_at' => 'datetime', 'size_bytes' => 'integer'];
    }
}
