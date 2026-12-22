<?php

namespace App\Http\Controllers;

use App\Actions\Clients\FindClient;
use App\Actions\Clients\Retire\AbandonClientRetirement;
use App\Actions\Clients\Retire\RetryClientRetirement;
use App\Actions\Clients\Retire\StartClientRetirement;
use App\Exceptions\ClientBusy;
use App\Http\Requests\Clients\RetireClientRequest;
use App\Http\Resources\ClientRetirementResource;
use App\Models\Client;
use App\Models\ClientRetirement;
use App\Models\User;
use App\Support\Clients\ClientServers;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * « Retirer le client »: the retirement starts, then is followed on its own
 * page (the client's page goes with its repository); once over, back to the
 * list of clients. Permissions: route middleware
 * (clients.retire, clients.abandon).
 */
final class ClientRetirementController extends Controller
{
    public function store(string $slug, RetireClientRequest $request, FindClient $findClient, ClientServers $servers, StartClientRetirement $start): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        $creation = Client::query()->inCreation()->where('slug', $slug)->first();

        if ($creation !== null && ! $creation->hasFailed()) {
            Inertia::flash('error', __('clients.retire.errors.creating'));

            return back();
        }

        if ($creation !== null) {
            [$repository, $name] = [$creation->repository, $creation->name];
        } else {
            $client = $findClient->handle($slug) ?? abort(404);
            [$repository, $name] = [$client->repository, $servers->row($client)->name()];
        }

        try {
            $retirement = $start->handle($repository, $slug, $name, $request->boolean('forget_backups'), $request->boolean('delete_repository'), $user);
        } catch (ClientBusy) {
            Inertia::flash('error', __('clients.retire.errors.busy'));

            return back();
        }

        Inertia::flash('success', __('clients.retire.flash.started'));

        return to_route('clients.retirements.show', $retirement);
    }

    /**
     * Followed until it is over, then back to the list of clients.
     */
    public function show(ClientRetirement $retirement): Response|RedirectResponse
    {
        if ($retirement->isDone()) {
            Inertia::flash('success', __('clients.retire.flash.done', ['name' => $retirement->name]));

            return to_route('clients.index');
        }

        if ($retirement->isAbandoned()) {
            return to_route('clients.show', $retirement->slug);
        }

        return Inertia::render('Clients/Retirement', [
            'retirement' => fn (): ClientRetirementResource => new ClientRetirementResource($retirement->load('launcher')),
        ]);
    }

    public function retry(ClientRetirement $retirement, RetryClientRetirement $retry): RedirectResponse
    {
        $retried = $retry->handle($retirement);
        Inertia::flash($retried ? 'success' : 'error', __($retried ? 'clients.retire.flash.retried' : 'clients.retire.flash.not_retryable'));

        return to_route('clients.retirements.show', $retirement);
    }

    public function abandon(ClientRetirement $retirement, Request $request, AbandonClientRetirement $abandon): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        $abandoned = $abandon->handle($retirement, $user);
        Inertia::flash($abandoned ? 'success' : 'error', __($abandoned ? 'clients.retire.flash.abandoned' : 'clients.retire.flash.not_abandonable'));

        return $abandoned ? to_route('clients.show', $retirement->slug) : to_route('clients.retirements.show', $retirement);
    }
}
