<?php

namespace App\Actions\Monitoring;

use App\Enums\AlertSeverity;
use App\Enums\RoleName;
use App\Models\MonitoringAlert;
use App\Models\User;
use App\Notifications\MonitoringAlertChanged;
use App\Support\Monitoring\AlertReport;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;

/**
 * What a call of Grafana says of its alerts: recorded, and for a critical one
 * announced to the administrators on their subscribed browsers, once when it
 * starts and once when it is over. Grafana repeats its calls (a reminder each
 * day, a call it believes lost): the same one again announces nothing.
 */
final class ReceiveAlerts
{
    public function __construct(private readonly RecordAlert $recordAlert) {}

    /**
     * @param  list<AlertReport>  $reports
     */
    public function handle(array $reports): void
    {
        Cache::lock(RecordAlert::LOCK, 30)->block(10, function () use ($reports): void {
            foreach ($reports as $report) {
                // The notification is queued in the same database: both or none.
                DB::transaction(fn () => $report->endedAt === null ? $this->started($report) : $this->ended($report));
            }
        });
    }

    private function started(AlertReport $report): void
    {
        $alert = $this->recordAlert->handle($report);

        if ($alert->severity !== AlertSeverity::Critical || $alert->start_notified_at !== null) {
            return;
        }

        $alert->forceFill(['start_notified_at' => now()])->save();
        $this->announce($alert, resolved: false);
    }

    private function ended(AlertReport $report): void
    {
        $alert = MonitoringAlert::query()->where('fingerprint', $report->fingerprint)->first();

        // Unknown, or a late call about an earlier start.
        if ($alert === null || $report->endedAt?->lessThan($alert->started_at) === true) {
            return;
        }

        $announced = $alert->start_notified_at !== null && $alert->end_notified_at === null;

        $alert->forceFill([
            'resolved_at' => $alert->resolved_at ?? $report->endedAt,
            'end_notified_at' => $announced ? now() : $alert->end_notified_at,
        ])->save();

        if ($announced) {
            $this->announce($alert, resolved: true);
        }
    }

    private function announce(MonitoringAlert $alert, bool $resolved): void
    {
        Notification::send(
            User::query()->whereHasRole(RoleName::Administrator->value)->whereNull('deactivated_at')->whereHas('pushSubscriptions')->get(),
            new MonitoringAlertChanged($alert, $resolved),
        );
    }
}
