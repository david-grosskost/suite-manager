<?php

namespace App\Http\Controllers;

use App\Actions\Extensions\ListExtensions;
use App\Actions\Extensions\UpdateExtension;
use App\Http\Requests\Extensions\ExtensionListRequest;
use App\Http\Requests\Extensions\UpdateExtensionRequest;
use App\Http\Resources\ExtensionResource;
use App\Jobs\SyncExtensionsInBackground;
use App\Models\Extension;
use App\Support\Extensions\ExtensionSyncStatus;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Projets › Extensions, for people with the extensions.manage permission
 * (everyone): the list read from GitHub, and what is set here.
 */
final class ExtensionController extends Controller
{
    /**
     * The list page: its rows come from data(), page by page.
     */
    public function index(ExtensionSyncStatus $status): Response
    {
        return Inertia::render('Extensions/Index', [
            'lastSync' => fn (): ?array => $status->last() === null ? null : [...$status->last(), 'running' => $status->isRunning()],
        ]);
    }

    /**
     * One page of the list (DataTables, sorted and searched on the server).
     */
    public function data(ExtensionListRequest $request, ListExtensions $listExtensions): JsonResponse
    {
        $list = $listExtensions->handle($request->searchWords(), $request->orderings(), $request->offset(), $request->limit());

        return $request->respond($list['total'], $list['filtered'], ExtensionResource::collection($list['extensions']));
    }

    /**
     * Change its « par défaut » or « active », from the list without a visit
     * (useHttp): the answer is the message to show and the saved row.
     */
    public function update(Extension $extension, UpdateExtensionRequest $request, UpdateExtension $updateExtension): JsonResponse
    {
        $updateExtension->handle($extension, $request->changes());

        return response()->json([
            'message' => __('extensions.flash.updated', ['name' => $extension->name]),
            'extension' => (new ExtensionResource($extension))->resolve($request),
        ]);
    }

    /**
     * « Synchroniser maintenant »: queued, its result shows on the page.
     */
    public function sync(ExtensionSyncStatus $status): RedirectResponse
    {
        if ($status->isRunning()) {
            Inertia::flash('error', __('extensions.flash.already_running'));

            return to_route('extensions.index');
        }

        $status->start();
        SyncExtensionsInBackground::dispatch();

        Inertia::flash('success', __('extensions.flash.queued'));

        return to_route('extensions.index');
    }
}
