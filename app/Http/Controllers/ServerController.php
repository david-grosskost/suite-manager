<?php

namespace App\Http\Controllers;

use App\Actions\Servers\CheckServerReachability;
use App\Actions\Servers\CreateServer;
use App\Actions\Servers\DeleteServer;
use App\Actions\Servers\ListServers;
use App\Actions\Servers\ReadServerInstallations;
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
    public function index(): Response
    {
        Gate::authorize('viewAny', Server::class);

        return Inertia::render('Servers/Index');
    }

    /**
     * One page of the servers list (DataTables, sorted and searched on the server).
     */
    public function data(ServerListRequest $request, ListServers $listServers, ReadServerInstallations $readInstallations): JsonResponse
    {
        Gate::authorize('viewAny', Server::class);

        $list = $listServers->handle(
            $request->searchWords(),
            $request->orderings(),
            $request->offset(),
            $request->limit(),
            $request->hostingProviderId(),
        );

        // Why each server cannot be deleted, if it cannot (its delete button says it).
        $installations = $readInstallations->handle($list['servers']);
        foreach ($list['servers'] as $server) {
            $server->setAttribute('delete_blocked_by', $installations[$server->id]->blockReason());
        }

        return $request->respond($list['total'], $list['filtered'], ServerResource::collection($list['servers']));
    }

    /**
     * The form recording a new server.
     */
    public function create(): Response
    {
        Gate::authorize('create', Server::class);

        return Inertia::render('Servers/Create', [
            'providers' => $this->providerOptions(),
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
    public function edit(Server $server, ReadServerInstallations $readInstallations): Response
    {
        Gate::authorize('update', $server);

        return Inertia::render('Servers/Edit', [
            'server' => new ServerResource($server->load('hostingProvider')),
            'providers' => $this->providerOptions(),
            // Read in GitHub (the productions): after the page.
            'installations' => Inertia::defer(fn (): array => $readInstallations->handle(collect([$server]))[$server->id]->toArray()),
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
     * Delete the server, when nothing is installed on it; otherwise say what is.
     */
    public function destroy(Server $server, DeleteServer $deleteServer): RedirectResponse
    {
        Gate::authorize('delete', $server);

        $kept = $deleteServer->handle($server);

        if ($kept !== null) {
            Inertia::flash('error', __('servers.flash.not_deleted', [
                'name' => $server->name,
                'reason' => mb_lcfirst(rtrim((string) $kept->blockReason(), '.')),
            ]));

            return back();
        }

        Inertia::flash('success', __('servers.flash.deleted', ['name' => $server->name]));

        return to_route('servers.index');
    }

    /**
     * Check at once that the server answers, without waiting for the next
     * scheduled check. Asked by the edit page without a visit (useHttp): the
     * answer is the message to show and the new dates of its « Statut » card.
     */
    public function checkReachability(Server $server, CheckServerReachability $checkReachability): JsonResponse
    {
        Gate::authorize('checkReachability', $server);

        $answer = $checkReachability->handle($server);

        return response()->json([
            'answered' => $answer->answered(),
            'message' => $answer->answered()
                ? __('servers.flash.reachable', ['name' => $server->name])
                : __('servers.flash.unreachable', [
                    'name' => $server->name,
                    'answer' => mb_lcfirst(__("servers.reachability.answers.{$answer->value}")),
                ]),
            'reachability' => (new ServerResource($server->load('hostingProvider')))->resolve(request())['reachability'],
        ]);
    }

    /**
     * The providers offered in the forms.
     *
     * @return list<array{value: int, label: string}>
     */
    private function providerOptions(): array
    {
        $options = [];

        foreach (HostingProvider::options() as $id => $name) {
            $options[] = ['value' => $id, 'label' => $name];
        }

        return $options;
    }
}
