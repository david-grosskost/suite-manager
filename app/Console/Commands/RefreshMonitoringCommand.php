<?php

namespace App\Console\Commands;

use App\Actions\Monitoring\RefreshBackups;
use App\Actions\Monitoring\RefreshMonitoring;
use App\Support\Monitoring\BackupReading;
use App\Support\Monitoring\MonitoringSettings;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/**
 * Reads the state of the servers and the sites and the alerts in Grafana, for
 * the pages, and every five minutes the backups. Run every minute by the
 * scheduler in production.
 */
#[Signature('monitoring:refresh')]
#[Description('Read the monitoring in Grafana and record it for the pages')]
final class RefreshMonitoringCommand extends Command
{
    /**
     * Execute the console command.
     */
    public function handle(MonitoringSettings $settings, RefreshMonitoring $refreshMonitoring, RefreshBackups $refreshBackups, BackupReading $backups): int
    {
        // Optional: not an error to report every minute.
        if (! $settings->isConfigured()) {
            $this->components->info(__('monitoring.not_configured.title'));

            return self::SUCCESS;
        }

        $failure = $refreshMonitoring->handle();

        // On its own: a failure of one does not hold the other.
        if ($backups->isDue()) {
            $failure = $refreshBackups->handle() ?? $failure;
        }

        if ($failure !== null) {
            $this->components->error($failure);

            return self::FAILURE;
        }

        $this->components->info(__('monitoring.flash.refreshed'));

        return self::SUCCESS;
    }
}
