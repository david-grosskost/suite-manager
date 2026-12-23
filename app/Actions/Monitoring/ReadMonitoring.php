<?php

namespace App\Actions\Monitoring;

use App\Enums\AlertSeverity;
use App\Models\MonitoredServer;
use App\Models\MonitoredSite;
use App\Models\MonitoringAlert;
use App\Support\Monitoring\MonitoringBoard;
use App\Support\Monitoring\MonitoringReading;
use App\Support\Monitoring\MonitoringSettings;

/**
 * What the monitoring last said, for the pages: the database only, never a
 * request to Grafana. The critical alerts first, then the latest ones.
 */
final class ReadMonitoring
{
    public function __construct(
        private readonly MonitoringSettings $settings,
        private readonly MonitoringReading $reading,
    ) {}

    public function handle(): MonitoringBoard
    {
        return new MonitoringBoard(
            configured: $this->settings->isConfigured(),
            current: $this->reading->isCurrent(),
            readAt: $this->reading->readAt(),
            failure: $this->reading->failure(),
            grafanaUrl: $this->settings->url(),
            servers: MonitoredServer::query()->orderBy('host')->get(),
            sites: MonitoredSite::query()->orderBy('address')->get(),
            alerts: MonitoringAlert::query()->current()->latest('started_at')->get()
                ->sortBy(fn (MonitoringAlert $alert): int => $alert->severity === AlertSeverity::Critical ? 0 : 1)
                ->values(),
        );
    }
}
