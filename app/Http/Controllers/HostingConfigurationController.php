<?php

namespace App\Http\Controllers;

use App\Actions\Hosting\ChooseStandbyServer;
use App\Actions\Hosting\ListStandbyLinks;
use App\Actions\Monitoring\ListServerLights;
use App\Actions\Monitoring\ReadMonitoring;
use App\Enums\PermissionName;
use App\Http\Requests\Hosting\ChooseStandbyServerRequest;
use App\Http\Resources\StandbyLinkResource;
use App\Models\Server;
use App\Support\Monitoring\ServerLight;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Hébergement › Configuration: the settings between the servers, first which
 * one takes over the productions of which other one. For people with the
 * servers.manage permission (route middleware).
 */
final class HostingConfigurationController extends Controller
{
    public function index(Request $request, ListStandbyLinks $listLinks, ReadMonitoring $readMonitoring, ListServerLights $listServers): Response
    {
        $board = $readMonitoring->handle();
        $canMonitor = $request->user()?->hasPermission(PermissionName::ViewMonitoring) === true;

        return Inertia::render('Hosting/Configuration', [
            'links' => StandbyLinkResource::collection($listLinks->handle()),
            'servers' => Server::query()->orderBy('name')->get(['id', 'name'])
                ->map(fn (Server $server): array => ['value' => $server->id, 'label' => $server->name]),
            'monitoring' => $canMonitor ? [
                'configured' => $board->configured,
                'current' => $board->current,
                'grafana_url' => $board->grafanaUrl,
                'servers' => array_map(fn (ServerLight $light): array => [
                    'name' => $light->name,
                    'measures' => match (true) {
                        ! $board->current => 'unknown',
                        $light->measures?->up === true => 'sends',
                        default => 'silent',
                    },
                ], $listServers->handle($board)),
            ] : null,
        ]);
    }

    /**
     * Choose a server's standby server: recorded only, nothing changes there.
     */
    public function chooseStandby(ChooseStandbyServerRequest $request, Server $server, ChooseStandbyServer $chooseStandby): RedirectResponse
    {
        $standby = $request->standby();
        $chooseStandby->handle($server, $standby);

        Inertia::flash('success', $standby === null
            ? __('hosting.flash.none', ['server' => $server->name])
            : __('hosting.flash.chosen', ['server' => $server->name, 'standby' => $standby->name]));

        return to_route('hosting.configuration');
    }
}
