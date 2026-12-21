<?php

namespace App\Http\Controllers;

use App\Actions\Clients\FindClient;
use App\Actions\Clients\ListClientReleases;
use App\Actions\Clients\ListClientRuns;
use App\Actions\Clients\ListClients;
use App\Actions\Clients\Mail\ReadClientMail;
use App\Actions\Clients\Move\ListMoveOptions;
use App\Actions\Clients\Move\StartClientMove;
use App\Actions\Clients\RefreshClients;
use App\Enums\PermissionName;
use App\Http\Requests\Clients\ClientListRequest;
use App\Http\Resources\ClientCreationResource;
use App\Http\Resources\ClientMoveResource;
use App\Http\Resources\ClientResource;
use App\Http\Resources\ClientRunResource;
use App\Http\Resources\ReleaseResource;
use App\Models\Client;
use App\Models\ClientMove;
use App\Support\Clients\ClientRefresh;
use App\Support\Clients\ClientServers;
use App\Support\Clients\ClientState;
use App\Support\GitHub\GitHubFailure;
use App\Support\LocalInstall;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Throwable;

/**
 * The clients' productions (« Clients »), as last read in GitHub (their
 * snapshots), for people with the clients.view permission (route middleware).
 */
final class ClientController extends Controller
{
    /**
     * Latest versions shown on a client's page.
     */
    public const int RELEASES_SHOWN = 5;

    /**
     * The clients list page: its rows come from data(), page by page, read
     * in the snapshots. Never refreshed yet (a new installation): a refresh
     * starts by itself.
     */
    public function index(ClientRefresh $refresh, RefreshClients $refreshClients): Response
    {
        if ($refresh->refreshedAt() === null && ! $refresh->isRunning()) {
            $refreshClients->handle();
        }

        return Inertia::render('Clients/Index', [
            'refreshedAt' => fn (): ?string => $refresh->refreshedAt()?->toIso8601String(),
            'refreshing' => fn (): bool => $refresh->isRunning(),
        ]);
    }

    /**
     * One page of the clients list (DataTables), from the database only.
     */
    public function data(ClientListRequest $request, ListClients $listClients): JsonResponse
    {
        $list = $listClients->handle($request->searchWords(), $request->orderings(), $request->offset(), $request->limit());

        return $request->respond($list['total'], $list['filtered'], ClientResource::collection($list['clients']));
    }

    /**
     * A client's page: its production and where it is hosted (its snapshot),
     * then its latest versions, the latest runs of its workflows and its
     * e-mail server, read from GitHub after the page is shown.
     */
    public function show(
        string $slug,
        Request $request,
        FindClient $findClient,
        ClientServers $servers,
        ListClientReleases $listReleases,
        ListClientRuns $listRuns,
        ReadClientMail $readMail,
        ListMoveOptions $moveOptions,
    ): Response {
        $creation = Client::query()->inCreation()->where('slug', $slug)->first();

        if ($creation !== null) {
            return Inertia::render('Clients/Creation', [
                'client' => fn (): ClientCreationResource => new ClientCreationResource($creation->load(['demo', 'productionServer', 'stagingServer', 'launcher'])),
            ]);
        }

        $client = $this->client($slug, $findClient);
        $user = $request->user();
        $canMail = $user?->hasPermission(PermissionName::ManageClientMail) === true;
        $canMove = $user?->hasPermission(PermissionName::MoveClients) === true;
        $canInstallLocally = $user?->hasPermission(PermissionName::LocalInstall) === true;
        $row = $servers->row($client);
        $promoted = Client::query()->where('repository', $client->repository)->whereNotNull('promoted_at')->with(['productionServer', 'demo'])->first();

        return Inertia::render('Clients/Show', [
            'client' => new ClientResource($row),
            // Launched here and not finished: the page keeps reading the runs.
            'following' => fn (): bool => StartClientMove::isBusy($client->repository),
            'move' => function () use ($client): ?ClientMoveResource {
                $move = ClientMove::query()->where('repository', $client->repository)->latest('id')->with(['productionServer', 'stagingServer', 'launcher'])->first();

                return $move === null ? null : new ClientMoveResource($move);
            },
            'moveOptions' => $canMove ? $moveOptions->handle($row) : null,
            'can' => [
                'deploy' => $user?->hasPermission(PermissionName::DeployClients) === true,
                'staging' => $user?->hasPermission(PermissionName::RefreshClientStaging) === true,
                'extensions' => $user?->hasPermission(PermissionName::InstallClientExtensions) === true,
                'mail' => $canMail,
                'move' => $canMove,
                'local_install' => $canInstallLocally,
            ],
            // « Installer en local »: the command, on the production's version.
            'localInstall' => $canInstallLocally ? LocalInstall::forClient($client) : null,
            // Taken to production by the suite-manager: where the admin password is.
            'promotion' => $promoted === null || $promoted->promoted_at === null ? null : [
                'at' => $promoted->promoted_at->toIso8601String(),
                'server' => $promoted->productionServer->name,
                'path' => "/srv/suitecrm/{$promoted->slug}/.env.local",
                'demo' => $promoted->demo?->name(),
            ],
            'mail' => $canMail
                ? Inertia::defer(fn (): array => $this->fromGitHub(fn (): array => $readMail->handle($client)->toArray()), 'mail')
                : null,
            'releases' => Inertia::defer(fn (): array => $this->fromGitHub(
                fn (): mixed => ReleaseResource::collection($listReleases->handle($client, self::RELEASES_SHOWN)),
            )),
            'runs' => Inertia::defer(fn (): array => $this->fromGitHub(
                fn (): mixed => ClientRunResource::collection($listRuns->handle($client)),
            )),
        ]);
    }

    /**
     * Read every client in GitHub again, in the background: the list follows
     * until it is over.
     */
    public function refresh(RefreshClients $refreshClients): RedirectResponse
    {
        if (! $refreshClients->handle()) {
            Inertia::flash('error', __('clients.flash.refresh_running'));
        }

        return to_route('clients.index');
    }

    /**
     * The client, or a 404 when no reachable repository has this slug.
     */
    private function client(string $slug, FindClient $findClient): ClientState
    {
        return $findClient->handle($slug) ?? abort(404);
    }

    /**
     * Something read from GitHub for the page, or why it could not be.
     *
     * @param  callable(): mixed  $read
     * @return array{items: mixed, error: string|null}
     */
    private function fromGitHub(callable $read): array
    {
        try {
            return ['items' => $read(), 'error' => null];
        } catch (Throwable $exception) {
            return ['items' => [], 'error' => __('clients.show.load_error', ['reason' => GitHubFailure::reason($exception)])];
        }
    }
}
