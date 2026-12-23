<?php

namespace App\Actions\Monitoring;

use App\Models\MonitoringAlert;
use App\Support\Monitoring\AlertReport;

/**
 * Records an alert under way: a new one, one that starts again (a later
 * start: its push notifications are due again), or the same one, with its
 * latest texts. One call at a time (the lock is the caller's).
 */
final class RecordAlert
{
    /**
     * Held by whoever changes the alerts: the reading of Grafana and its calls
     * may come at the same second.
     */
    public const string LOCK = 'monitoring.alerts';

    public function handle(AlertReport $report): MonitoringAlert
    {
        $alert = MonitoringAlert::query()->firstOrNew(['fingerprint' => $report->fingerprint]);

        if (! $alert->exists || $report->startedAt->greaterThan($alert->started_at)) {
            $alert->fill(['started_at' => $report->startedAt, 'resolved_at' => null, 'start_notified_at' => null, 'end_notified_at' => null]);
        }

        $alert->fill([
            'name' => $report->name,
            'severity' => $report->severity,
            'server' => $report->server,
            'client' => $report->client,
            'environment' => $report->environment,
            'site' => $report->site,
            'summary' => $report->summary,
            'description' => $report->description,
        ])->save();

        return $alert;
    }
}
