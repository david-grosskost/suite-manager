<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * A server, as last measured by the monitoring (RefreshMonitoring). Not a
 * recorded Server: Grafana may know one the suite-manager does not, and the
 * reverse.
 *
 * @property int $id
 * @property string $host its full address
 * @property bool|null $up whether its measures still arrive
 * @property float|null $cpu from 0 to 1
 * @property float|null $memory from 0 to 1
 * @property float|null $disk from 0 to 1
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
#[Fillable(['host', 'up', 'cpu', 'memory', 'disk'])]
class MonitoredServer extends Model
{
    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['up' => 'boolean', 'cpu' => 'float', 'memory' => 'float', 'disk' => 'float'];
    }
}
