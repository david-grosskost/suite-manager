<?php

namespace App\Http\Controllers;

use App\Actions\Clients\ListClients;
use App\Actions\Clients\ReadClients;
use App\Actions\Clients\RefreshClients;
use App\Http\Requests\Clients\ClientListRequest;
use App\Http\Resources\ClientResource;
use App\Support\GitHub\GitHubFailure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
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
     * Read GitHub again at the next page of the list.
     */
    public function refresh(RefreshClients $refreshClients): RedirectResponse
    {
        $refreshClients->handle();

        Inertia::flash('success', __('clients.flash.refreshed'));

        return to_route('clients.index');
    }
}
