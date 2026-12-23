<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * How often a server copies a production, and where; or why it does not
 * (RefreshBackups).
 *
 * @property int $id
 * @property string $server the full address of the server it runs on
 * @property string $client the client's slug
 * @property string|null $kept_on the full address of its standby server
 * @property int|null $interval_seconds null: no copy
 * @property string|null $disabled_reason off, no-host, invalid, not-prepared or stopped
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
#[Fillable(['server', 'client', 'kept_on', 'interval_seconds', 'disabled_reason'])]
class StandbyPlan extends Model
{
    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['interval_seconds' => 'integer'];
    }
}
