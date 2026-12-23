<?php

namespace App\Actions\Monitoring;

use App\Http\Integrations\Grafana\GrafanaConnector;
use App\Http\Integrations\Grafana\Requests\ListActiveAlerts;
use App\Http\Integrations\Grafana\Requests\QueryMeasures;
use App\Models\MonitoredServer;
use App\Models\MonitoredSite;
use App\Models\MonitoringAlert;
use App\Support\Monitoring\AlertReport;
use App\Support\Monitoring\GrafanaFailure;
use App\Support\Monitoring\Measures;
use App\Support\Monitoring\MonitoringReading;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Reads in Grafana the state of the servers and the sites and the alerts
 * under way, and records them for the pages, which never read Grafana. Both
 * or nothing: a failed reading leaves what was recorded, and says so.
 */
final class RefreshMonitoring
{
    /** Alerts over are kept this long. */
    public const int KEPT_DAYS = 30;

    public function __construct(
        private readonly GrafanaConnector $grafana,
        private readonly MonitoringReading $reading,
        private readonly RecordAlert $recordAlert,
    ) {}

    /**
     * Null when everything was read, else why it could not be.
     */
    public function handle(): ?string
    {
        try {
            $measures = Measures::fromPrometheus($this->grafana->send(new QueryMeasures)->json());
            $alerts = $this->grafana->send(new ListActiveAlerts)->array();

            Cache::lock(RecordAlert::LOCK, 30)->block(10, fn () => DB::transaction(function () use ($measures, $alerts): void {
                $this->recordMeasures($measures);
                $this->recordAlerts($alerts);
            }));
        } catch (Throwable $exception) {
            $reason = GrafanaFailure::reason($exception);
            $this->reading->failed($reason);

            return $reason;
        }

        $this->reading->succeeded();

        return null;
    }

    private function recordMeasures(Measures $measures): void
    {
        // Gone from Grafana: a server removed, a client moved.
        MonitoredServer::query()->delete();
        MonitoredSite::query()->delete();

        foreach ($measures->servers as $server) {
            MonitoredServer::query()->create($server);
        }

        foreach ($measures->sites as $site) {
            MonitoredSite::query()->create($site);
        }
    }

    /**
     * @param  array<mixed>  $alerts
     */
    private function recordAlerts(array $alerts): void
    {
        $active = [];

        foreach ($alerts as $alert) {
            $report = is_array($alert) ? AlertReport::fromGrafana($alert) : null;

            if ($report !== null) {
                $recorded = $this->recordAlert->handle($report);
                // Grafana has the last word: under way, whatever a call said.
                $recorded->forceFill(['resolved_at' => null])->save();
                $active[] = $recorded->id;
            }
        }

        MonitoringAlert::query()->current()->whereNotIn('id', $active)->update(['resolved_at' => now()]);
        MonitoringAlert::query()->where('resolved_at', '<', now()->subDays(self::KEPT_DAYS))->delete();
    }
}
