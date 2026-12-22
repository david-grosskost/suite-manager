<?php

namespace App\Http\Controllers;

use App\Actions\Clients\Move\AbandonClientMove;
use App\Actions\Clients\Move\MarkMoveCleaned;
use App\Actions\Clients\Move\RetryClientMove;
use App\Actions\Clients\Move\StartClientMove;
use App\Exceptions\ClientBusy;
use App\Exceptions\PendingKeyKept;
use App\Http\Requests\Clients\MoveClientRequest;
use App\Models\ClientMove;
use App\Models\User;
use App\Support\Clients\ClientState;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;

/**
 * « Modifier l'emplacement sur les serveurs » of a client: the move starts,
 * then is followed on the client's page, where a stopped one can be
 * « Relancer » when nothing changed for the client, or given up with
 * « Abandonner ». Permissions: route middleware (clients.move,
 * clients.abandon).
 */
final class ClientMoveController extends Controller
{
    public function store(string $slug, MoveClientRequest $request, StartClientMove $start): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        try {
            $start->handle($request->row(), $request->productionServer(), $request->stagingServer(), $user);
        } catch (ClientBusy) {
            Inertia::flash('error', __('clients.move.errors.busy'));

            return back();
        }

        Inertia::flash('success', __('clients.move.flash.started'));

        return to_route('clients.show', $slug);
    }

    public function retry(ClientMove $move, RetryClientMove $retry): RedirectResponse
    {
        try {
            $retried = $retry->handle($move);
        } catch (ClientBusy) {
            Inertia::flash('error', __('clients.move.errors.busy'));

            return back();
        }

        Inertia::flash($retried ? 'success' : 'error', __($retried ? 'clients.move.flash.retried' : 'clients.move.flash.not_retryable'));

        return to_route('clients.show', self::slug($move));
    }

    public function abandon(ClientMove $move, Request $request, AbandonClientMove $abandon): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        try {
            $abandoned = $abandon->handle($move, $user);
        } catch (PendingKeyKept $exception) {
            Inertia::flash('error', __('clients.move.flash.key_kept', ['reason' => $exception->getMessage()]));

            return to_route('clients.show', self::slug($move));
        }

        Inertia::flash($abandoned ? 'success' : 'error', __($abandoned ? 'clients.move.flash.abandoned' : 'clients.move.flash.not_abandonable'));

        return to_route('clients.show', self::slug($move));
    }

    public function cleaned(ClientMove $move, MarkMoveCleaned $markCleaned): RedirectResponse
    {
        $markCleaned->handle($move);
        Inertia::flash('success', __('clients.move.flash.cleaned'));

        return to_route('clients.show', self::slug($move));
    }

    private static function slug(ClientMove $move): string
    {
        return (new ClientState($move->repository, ''))->slug();
    }
}
