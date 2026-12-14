<?php

namespace App\Http\Controllers;

use App\Actions\Servers\CountServersByStatus;
use App\Actions\Servers\CreateServer;
use App\Actions\Servers\ListServers;
use App\Actions\Servers\ReactivateServer;
use App\Actions\Servers\RetireServer;
use App\Actions\Servers\UpdateServer;
use App\Http\Requests\Servers\ServerListRequest;
use App\Http\Requests\Servers\StoreServerRequest;
use App\Http\Requests\Servers\UpdateServerRequest;
use App\Http\Resources\ServerResource;
use App\Models\HostingProvider;
use App\Models\Server;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The platform's servers, for people with the servers.manage permission.
 */
final class ServerController extends Controller
{
    /**
     * The servers list page: its rows come from data(), page by page.
     */
    public function index(CountServersByStatus $countServers): Response
    {
        Gate::authorize('viewAny', Server::class);

        return Inertia::render('Servers/Index', [
            'counts' => $countServers->handle(),
        ]);
    }

    /**
     * One page of the servers list (DataTables, sorted and searched on the server).
     */
    public function data(ServerListRequest $request, ListServers $listServers): JsonResponse
    {
        Gate::authorize('viewAny', Server::class);

        $list = $listServers->handle(
            $request->status(),
            $request->searchWords(),
            $request->orderings(),
            $request->offset(),
            $request->limit(),
            $request->hostingProviderId(),
        );

        return $request->respond($list['total'], $list['filtered'], ServerResource::collection($list['servers']));
    }

    /**
     * The form recording a new server.
     */
    public function create(): Response
    {
        Gate::authorize('create', Server::class);

        return Inertia::render('Servers/Create', [
            'providers' => $this->providerOptions(null),
        ]);
    }

    /**
     * Record the server.
     */
    public function store(StoreServerRequest $request, CreateServer $createServer): RedirectResponse
    {
        $server = $createServer->handle($request->details());

        Inertia::flash('success', __('servers.flash.created', ['name' => $server->name]));

        return to_route('servers.index');
    }

    /**
     * The edit form.
     */
    public function edit(Server $server): Response
    {
        Gate::authorize('update', $server);

        return Inertia::render('Servers/Edit', [
            'server' => new ServerResource($server->load('hostingProvider')),
            'providers' => $this->providerOptions($server->hosting_provider_id),
        ]);
    }

    /**
     * Save the server's details.
     */
    public function update(UpdateServerRequest $request, Server $server, UpdateServer $updateServer): RedirectResponse
    {
        $updateServer->handle($server, $request->details());

        Inertia::flash('success', __('servers.flash.updated', ['name' => $server->name]));

        return to_route('servers.index');
    }

    /**
     * Take the server out of service.
     */
    public function retire(Server $server, RetireServer $retireServer): RedirectResponse
    {
        Gate::authorize('retire', $server);

        $retireServer->handle($server);

        Inertia::flash('success', __('servers.flash.retired', ['name' => $server->name]));

        return back();
    }

    /**
     * Put the server back in service.
     */
    public function reactivate(Server $server, ReactivateServer $reactivateServer): RedirectResponse
    {
        Gate::authorize('reactivate', $server);

        $reactivateServer->handle($server);

        Inertia::flash('success', __('servers.flash.reactivated', ['name' => $server->name]));

        return back();
    }

    /**
     * The providers offered in the forms: the active ones, plus the one the
     * edited server already has.
     *
     * @return list<array{value: int, label: string}>
     */
    private function providerOptions(?int $currentId): array
    {
        $options = [];

        foreach (HostingProvider::options($currentId) as $id => $name) {
            $options[] = ['value' => $id, 'label' => $name];
        }

        return $options;
    }
}
