<?php

namespace App\Http\Controllers;

use App\Actions\Clients\FindClient;
use App\Actions\Clients\Scan\StartClientScan;
use App\Exceptions\ClientScanRefused;
use App\Models\User;
use App\Support\GitHub\GitHubFailure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Throwable;

/**
 * « Scanner maintenant », followed on the client's page. Permission: route
 * middleware (clients.scan).
 */
final class ClientScanController extends Controller
{
    public function store(string $slug, Request $request, FindClient $findClient, StartClientScan $startScan): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);
        $client = $findClient->handle($slug) ?? abort(404);

        try {
            $startScan->handle($client, $user);
            Inertia::flash('success', __('clients.scans.launched'));
        } catch (ClientScanRefused $exception) {
            Inertia::flash('error', $exception->getMessage());
        } catch (Throwable $exception) {
            Inertia::flash('error', __('clients.flash.launch_failed', ['reason' => GitHubFailure::reason($exception)]));
        }

        return to_route('clients.show', $slug);
    }
}
