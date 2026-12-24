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
use App\Actions\Clients\Scan\ReadClientScans;
use App\Actions\Clients\Standby\ReadClientStandby;
use App\Actions\Monitoring\ReadClientBackups;
use App\Actions\Monitoring\ReadMonitoring;
use App\Enums\PermissionName;
use App\Enums\StandbyChange;
use App\Http\Requests\Clients\ClientListRequest;
use App\Http\Resources\ClientBackupsResource;
use App\Http\Resources\ClientCreationResource;
use App\Http\Resources\ClientMoveResource;
use App\Http\Resources\ClientResource;
use App\Http\Resources\ClientRetirementResource;
use App\Http\Resources\ClientRunResource;
use App\Http\Resources\ClientSecurityResource;
use App\Http\Resources\ReleaseResource;
use App\Http\Resources\SiteLightResource;
use App\Models\Client;
use App\Models\ClientMove;
use App\Models\ClientRetirement;
use App\Support\Clients\ClientRefresh;
use App\Support\Clients\ClientServers;
use App\Support\Clients\ClientState;
use App\Support\Clients\RetirementTargets;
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
     * Latest retirements shown under the list of clients.
     */
    public const int RETIREMENTS_SHOWN = 10;

    /**
     * The clients list page: its rows come from data(), page by page, read
     * in the snapshots. Never refreshed yet (a new installation): a refresh
     * starts by itself.
     */
    public function index(Request $request, ClientRefresh $refresh, RefreshClients $refreshClients): Response
    {
        if ($refresh->refreshedAt() === null && ! $refresh->isRunning()) {
            $refreshClients->handle();
        }

        $canRetire = $request->user()?->hasPermission(PermissionName::RetireClients) === true;

        return Inertia::render('Clients/Index', [
            'refreshedAt' => fn (): ?string => $refresh->refreshedAt()?->toIso8601String(),
            'refreshing' => fn (): bool => $refresh->isRunning(),
            // « Retirer le client »: the latest ones, kept as their trace.
            'retirements' => fn (): array => $canRetire
                ? ClientRetirementResource::collection(ClientRetirement::query()->with('launcher')->latest('id')->limit(self::RETIREMENTS_SHOWN)->get())->resolve()
                : [],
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
     * then its latest versions, the latest runs of its workflows, its e-mail
     * server and its standby setting, read from GitHub after the page is shown.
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
        ReadClientScans $readScans,
        ReadMonitoring $readMonitoring,
        ReadClientBackups $readBackups,
        ReadClientStandby $readStandby,
    ): Response {
        $creation = Client::query()->inCreation()->where('slug', $slug)->first();

        $canRetire = $request->user()?->hasPermission(PermissionName::RetireClients) === true;

        if ($creation !== null) {
            $creation->load(['demo', 'productionServer.standbyServer', 'stagingServer', 'launcher']);

            return Inertia::render('Clients/Creation', [
                'client' => fn (): ClientCreationResource => new ClientCreationResource($creation),
                // A creation that stopped can be retired; one at work cannot.
                'canRetire' => $canRetire && $creation->hasFailed(),
                'retireTargets' => $canRetire ? RetirementTargets::ofCreation($creation)->toArray() : null,
                'retirementId' => fn (): ?int => self::retirementId($creation->repository),
            ]);
        }

        $client = $this->client($slug, $findClient);
        $user = $request->user();
        $canMail = $user?->hasPermission(PermissionName::ManageClientMail) === true;
        $canDeploy = $user?->hasPermission(PermissionName::DeployClients) === true;
        $canMove = $user?->hasPermission(PermissionName::MoveClients) === true;
        $canMonitor = $user?->hasPermission(PermissionName::ViewMonitoring) === true;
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
            // Its latest scans, read again while one runs.
            'security' => fn (): ClientSecurityResource => new ClientSecurityResource($readScans->handle($client)),
            // The light of the monitoring page.
            'monitoring' => fn (): ?SiteLightResource => $canMonitor
                ? new SiteLightResource($readMonitoring->handle()->client($client->slug(), $row->name()))
                : null,
            // Its backups and its standby copies, as last published.
            'backups' => fn (): ?ClientBackupsResource => $canMonitor ? new ClientBackupsResource($readBackups->handle($row)) : null,
            'moveOptions' => $canMove ? $moveOptions->handle($row) : null,
            'can' => [
                'deploy' => $canDeploy,
                'staging' => $user?->hasPermission(PermissionName::RefreshClientStaging) === true,
                'extensions' => $user?->hasPermission(PermissionName::InstallClientExtensions) === true,
                'mail' => $canMail,
                'standby' => $user?->hasPermission(PermissionName::ManageClientStandby) === true,
                'move' => $canMove,
                'local_install' => $canInstallLocally,
                'retire' => $canRetire,
                'scan' => $user?->hasPermission(PermissionName::ScanClients) === true,
            ],
            'retireTargets' => $canRetire ? RetirementTargets::ofRow($row)->toArray() : null,
            // A retirement under way: followed on its own page.
            'retirementId' => fn (): ?int => self::retirementId($client->repository),
            // « Installer en local »: the command, on the production's version.
            'localInstall' => $canInstallLocally ? LocalInstall::forClient($client) : null,
            // Taken to production by the suite-manager: where the admin password is,
            // for the people who work on the servers.
            'promotion' => $promoted === null || $promoted->promoted_at === null ? null : [
                'at' => $promoted->promoted_at->toIso8601String(),
                'server' => $canDeploy ? $promoted->productionServer->name : null,
                'path' => $canDeploy ? "/srv/suitecrm/{$promoted->slug}/.env.local" : null,
                'demo' => $promoted->demo?->name(),
            ],
            'mail' => $canMail
                ? Inertia::defer(fn (): array => $this->fromGitHub(fn (): array => $readMail->handle($client)->toArray()), 'mail')
                : null,
            // The standby copy chosen, beside what the server does (backups).
            'standby' => $canMonitor
                ? Inertia::defer(fn (): array => $this->fromGitHub(function () use ($client, $row, $readStandby, $readBackups): array {
                    $settings = $readStandby->handle($client);
                    $page = $readBackups->handle($row);

                    return [
                        ...$settings->toArray(),
                        'change' => StandbyChange::of($settings, $page->plan, $client->deployedAt, $page->board->readAt)->value,
                    ];
                }), 'standby')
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
     * The retirement of the client not finished yet, if any.
     */
    private static function retirementId(string $repository): ?int
    {
        $id = ClientRetirement::query()->where('repository', $repository)->unfinished()->latest('id')->value('id');

        return is_int($id) ? $id : null;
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
