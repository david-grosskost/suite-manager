<?php

namespace App\Http\Controllers;

use App\Actions\HostingProviders\CountHostingProvidersByStatus;
use App\Actions\HostingProviders\CreateHostingProvider;
use App\Actions\HostingProviders\DeactivateHostingProvider;
use App\Actions\HostingProviders\ListHostingProviders;
use App\Actions\HostingProviders\ReactivateHostingProvider;
use App\Actions\HostingProviders\UpdateHostingProvider;
use App\Http\Requests\HostingProviders\HostingProviderListRequest;
use App\Http\Requests\HostingProviders\StoreHostingProviderRequest;
use App\Http\Requests\HostingProviders\UpdateHostingProviderRequest;
use App\Http\Resources\HostingProviderResource;
use App\Models\HostingProvider;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The hosting providers offered in the server form, for people with the
 * servers.manage permission.
 */
final class HostingProviderController extends Controller
{
    /**
     * The providers list page: its rows come from data(), page by page.
     */
    public function index(CountHostingProvidersByStatus $countProviders): Response
    {
        Gate::authorize('viewAny', HostingProvider::class);

        return Inertia::render('HostingProviders/Index', [
            'counts' => $countProviders->handle(),
        ]);
    }

    /**
     * One page of the providers list (DataTables, sorted and searched on the server).
     */
    public function data(HostingProviderListRequest $request, ListHostingProviders $listProviders): JsonResponse
    {
        Gate::authorize('viewAny', HostingProvider::class);

        $list = $listProviders->handle(
            $request->status(),
            $request->searchWords(),
            $request->orderings(),
            $request->offset(),
            $request->limit(),
        );

        return $request->respond($list['total'], $list['filtered'], HostingProviderResource::collection($list['providers']));
    }

    /**
     * The form adding a provider.
     */
    public function create(): Response
    {
        Gate::authorize('create', HostingProvider::class);

        return Inertia::render('HostingProviders/Create');
    }

    /**
     * Add the provider.
     */
    public function store(StoreHostingProviderRequest $request, CreateHostingProvider $createProvider): RedirectResponse
    {
        $provider = $createProvider->handle($request->providerName());

        Inertia::flash('success', __('hosting_providers.flash.created', ['name' => $provider->name]));

        return to_route('hosting-providers.index');
    }

    /**
     * The edit form.
     */
    public function edit(HostingProvider $hostingProvider): Response
    {
        Gate::authorize('update', $hostingProvider);

        return Inertia::render('HostingProviders/Edit', [
            'provider' => new HostingProviderResource($hostingProvider->loadCount('servers')),
        ]);
    }

    /**
     * Save the new name.
     */
    public function update(UpdateHostingProviderRequest $request, HostingProvider $hostingProvider, UpdateHostingProvider $updateProvider): RedirectResponse
    {
        $updateProvider->handle($hostingProvider, $request->providerName());

        Inertia::flash('success', __('hosting_providers.flash.updated', ['name' => $hostingProvider->name]));

        return to_route('hosting-providers.index');
    }

    /**
     * Stop offering the provider.
     */
    public function deactivate(HostingProvider $hostingProvider, DeactivateHostingProvider $deactivateProvider): RedirectResponse
    {
        Gate::authorize('deactivate', $hostingProvider);

        $deactivateProvider->handle($hostingProvider);

        Inertia::flash('success', __('hosting_providers.flash.deactivated', ['name' => $hostingProvider->name]));

        return back();
    }

    /**
     * Offer the provider again.
     */
    public function reactivate(HostingProvider $hostingProvider, ReactivateHostingProvider $reactivateProvider): RedirectResponse
    {
        Gate::authorize('reactivate', $hostingProvider);

        $reactivateProvider->handle($hostingProvider);

        Inertia::flash('success', __('hosting_providers.flash.reactivated', ['name' => $hostingProvider->name]));

        return back();
    }
}
