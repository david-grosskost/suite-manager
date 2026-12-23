<?php

namespace App\Http\Controllers;

use App\Actions\Monitoring\ListServerLights;
use App\Actions\Monitoring\ListSiteLights;
use App\Actions\Monitoring\ReadBackups;
use App\Actions\Monitoring\ReadMonitoring;
use App\Actions\Monitoring\RefreshBackups;
use App\Actions\Monitoring\RefreshMonitoring;
use App\Http\Resources\MonitoringAlertResource;
use App\Http\Resources\ServerLightResource;
use App\Http\Resources\SiteLightResource;
use App\Support\Monitoring\MonitoringSettings;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Hébergement › Surveillance: the servers, the clients' productions and the
 * alerts, as last read in Grafana, for people with the monitoring.view
 * permission (route middleware).
 */
final class MonitoringController extends Controller
{
    public function index(ReadMonitoring $readMonitoring, ReadBackups $readBackups, ListServerLights $listServers, ListSiteLights $listSites): Response
    {
        $board = $readMonitoring->handle();

        return Inertia::render('Monitoring/Index', [
            'configured' => $board->configured,
            'current' => $board->current,
            'readAt' => $board->readAt?->toIso8601String(),
            'failure' => $board->failure,
            'grafanaUrl' => $board->grafanaUrl,
            'servers' => ServerLightResource::collection($listServers->handle($board)),
            'sites' => SiteLightResource::collection($listSites->handle($board, $readBackups->handle())),
            'alerts' => MonitoringAlertResource::collection($board->alerts),
        ]);
    }

    /**
     * « Actualiser »: read Grafana at once, without waiting for the next
     * scheduled reading, the backups included (thirty seconds at most).
     */
    public function refresh(MonitoringSettings $settings, RefreshMonitoring $refreshMonitoring, RefreshBackups $refreshBackups): RedirectResponse
    {
        $failure = $settings->isConfigured()
            ? $refreshMonitoring->handle() ?? $refreshBackups->handle()
            : __('monitoring.not_configured.title');

        $failure === null
            ? Inertia::flash('success', __('monitoring.flash.refreshed'))
            : Inertia::flash('error', $failure);

        return to_route('monitoring.index');
    }
}
