<?php

namespace App\Models;

use App\Enums\AlertSeverity;
use Database\Factories\MonitoringAlertFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * An alert of the monitoring: its latest start, whether it is over, and the
 * push notifications sent for it. Read in Grafana every minute
 * (RefreshMonitoring) and announced by its calls (ReceiveAlerts). Its texts
 * come from outside: shown as text, never as HTML.
 *
 * @property int $id
 * @property string $fingerprint
 * @property string $name
 * @property AlertSeverity $severity
 * @property string|null $server the server's full address
 * @property string|null $client the client's slug
 * @property string|null $environment
 * @property string|null $site the address, for an alert about a site
 * @property string $summary
 * @property string|null $description what to do
 * @property Carbon $started_at
 * @property Carbon|null $resolved_at
 * @property Carbon|null $start_notified_at
 * @property Carbon|null $end_notified_at
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
#[Fillable([
    'fingerprint', 'name', 'severity', 'server', 'client', 'environment', 'site', 'summary', 'description',
    'started_at', 'resolved_at', 'start_notified_at', 'end_notified_at',
])]
class MonitoringAlert extends Model
{
    /** @use HasFactory<MonitoringAlertFactory> */
    use HasFactory;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'severity' => AlertSeverity::class,
            'started_at' => 'datetime',
            'resolved_at' => 'datetime',
            'start_notified_at' => 'datetime',
            'end_notified_at' => 'datetime',
        ];
    }

    /**
     * The alerts not over yet.
     *
     * @param  Builder<MonitoringAlert>  $query
     */
    #[Scope]
    protected function current(Builder $query): void
    {
        $query->whereNull('resolved_at');
    }
}
