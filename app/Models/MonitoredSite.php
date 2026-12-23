<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * A site, as last tested by the monitoring (RefreshMonitoring): a client's
 * production, or an address added by hand on a server.
 *
 * @property int $id
 * @property string $address crm.atelier-martin.fr
 * @property string $server the full address of the server that tests it
 * @property string|null $client the client's slug
 * @property string|null $environment prod, demo or staging
 * @property bool|null $up
 * @property int|null $duration_ms
 * @property int|null $certificate_days
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
#[Fillable(['address', 'server', 'client', 'environment', 'up', 'duration_ms', 'certificate_days'])]
class MonitoredSite extends Model
{
    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['up' => 'boolean', 'duration_ms' => 'integer', 'certificate_days' => 'integer'];
    }
}
