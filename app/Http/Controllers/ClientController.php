<?php

namespace App\Http\Controllers;

use App\Actions\Clients\FindClient;
use App\Actions\Clients\ListClientReleases;
use App\Actions\Clients\ListClientRuns;
use App\Actions\Clients\ListClients;
use App\Actions\Clients\Mail\ReadClientMail;
use App\Actions\Clients\ReadClients;
use App\Actions\Clients\RefreshClients;
use App\Enums\PermissionName;
use App\Http\Requests\Clients\ClientListRequest;
use App\Http\Resources\ClientCreationResource;
use App\Http\Resources\ClientResource;
use App\Http\Resources\ClientRunResource;
use App\Http\Resources\ReleaseResource;
use App\Models\Client;
use App\Models\ClientRun;
use App\Support\Clients\ClientServers;
use App\Support\Clients\ClientState;
use App\Support\GitHub\GitHubFailure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Inertia\Inertia;
use Inertia\Response;
use Throwable;

/**
 * The clients' productions (« Clients »), read from GitHub, for people with
 * the clients.view permission (route middleware).
 */
final class ClientController extends Controller
{
    /**
     * Latest versions shown on a client's page.
     */
    public const int RELEASES_SHOWN = 5;

    /**
     * The clients list page: its rows come from data(), page by page.
     */
    public function index(): Response
    {
        return Inertia::render('Clients/Index', [
            'cacheMinutes' => ReadClients::CACHE_MINUTES,
        ]);
    }

    /**
     * One page of the clients list (DataTables). GitHub out of reach: an error
     * the table shows, the reason in the log.
     */
    public function data(ClientListRequest $request, ListClients $listClients): JsonResponse
    {
        try {
            $list = $listClients->handle($request->searchWords(), $request->orderings(), $request->offset(), $request->limit());
        } catch (Throwable $exception) {
            Log::warning('Clients list: GitHub could not be read.', ['reason' => GitHubFailure::reason($exception)]);

            return response()->json(['message' => __('clients.index.load_error')], 502);
        }

        return $request->respond($list['total'], $list['filtered'], ClientResource::collection($list['clients']));
    }

    /**
     * A client's page: its production, its latest versions and the latest
     * runs of its workflows (read from GitHub after the page is shown).
     */
    public function show(
        string $slug,
        Request $request,
        FindClient $findClient,
        ClientServers $servers,
        ListClientReleases $listReleases,
        ListClientRuns $listRuns,
        ReadClientMail $readMail,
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
        $promoted = Client::query()->where('repository', $client->repository)->whereNotNull('promoted_at')->with(['productionServer', 'demo'])->first();

        return Inertia::render('Clients/Show', [
            'client' => new ClientResource($servers->row($client)),
            // Launched here and not finished: the page keeps reading the runs.
            'following' => fn (): bool => ClientRun::query()->where('repository', $client->repository)->inProgress()->exists(),
            'can' => [
                'deploy' => $user?->hasPermission(PermissionName::DeployClients) === true,
                'staging' => $user?->hasPermission(PermissionName::RefreshClientStaging) === true,
                'extensions' => $user?->hasPermission(PermissionName::InstallClientExtensions) === true,
                'mail' => $canMail,
            ],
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
     * Read GitHub again at the next page of the list.
     */
    public function refresh(RefreshClients $refreshClients): RedirectResponse
    {
        $refreshClients->handle();

        Inertia::flash('success', __('clients.flash.refreshed'));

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
