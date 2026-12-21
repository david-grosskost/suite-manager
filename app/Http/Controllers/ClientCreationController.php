<?php

namespace App\Http\Controllers;

use App\Actions\Clients\Creation\RetryClient;
use App\Actions\Clients\Creation\StartClient;
use App\Http\Requests\Clients\StartClientRequest;
use App\Models\Client;
use App\Models\ClientRetirement;
use App\Models\Demo;
use App\Models\Server;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * « Passer en prod » from a ready demo: the form, the start, and « Relancer »
 * after a failed step. The client's page follows the steps (ClientController::show).
 */
final class ClientCreationController extends Controller
{
    public function create(Demo $demo): Response
    {
        Gate::authorize('promote', $demo);

        $servers = Server::query()->orderBy('name')->get();

        return Inertia::render('Clients/Create', [
            'demo' => [
                'id' => $demo->id,
                'client_name' => $demo->client_name,
                'name' => $demo->name(),
                'server_id' => $demo->server_id,
            ],
            'productionServers' => $servers->where('hosts_production', true)->map(fn (Server $server): array => [
                'id' => $server->id,
                'name' => $server->name,
                'host' => $server->host,
                'unreachable' => $server->isUnreachable(),
            ])->values(),
            'stagingServers' => $servers->where('hosts_staging', true)->map(fn (Server $server): array => [
                'id' => $server->id,
                'name' => $server->name,
                'host' => $server->host,
            ])->values(),
            'repositoryPrefix' => Client::repositoryFor(''),
        ]);
    }

    public function store(StartClientRequest $request, Demo $demo, StartClient $startClient): RedirectResponse
    {
        Gate::authorize('promote', $demo);

        /** @var User $user */
        $user = $request->user();
        $client = $startClient->handle($demo, $request->string('name')->trim()->toString(), $request->productionServer(), $request->stagingServer(), $user);

        Inertia::flash('success', __('clients.creation.flash.started', ['name' => $client->name]));

        return to_route('clients.show', $client->slug);
    }

    public function retry(Request $request, Client $client, RetryClient $retryClient): RedirectResponse
    {
        // Never while the client is being retired.
        if ($client->canRetry() && ! ClientRetirement::query()->where('repository', $client->repository)->unfinished()->exists()) {
            $retryClient->handle($client);
            Inertia::flash('success', __('clients.creation.flash.retried'));
        }

        return to_route('clients.show', $client->slug);
    }
}
