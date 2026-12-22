<?php

namespace App\Http\Controllers;

use App\Actions\Demos\UpdateDemo;
use App\Models\Demo;
use App\Models\User;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;

/**
 * « Mettre à jour » a ready demo to the latest version of the core. The same
 * button launches it again after a failure.
 */
final class DemoUpdateController extends Controller
{
    public function store(Demo $demo, #[CurrentUser] User $user, UpdateDemo $updateDemo): RedirectResponse
    {
        Gate::authorize('update', $demo);

        if ($demo->server->isUnreachable()) {
            Inertia::flash('error', __('demos.update.flash.server_unreachable', ['server' => $demo->server->name]));
        } elseif ($updateDemo->handle($demo, $user)) {
            Inertia::flash('success', __('demos.update.flash.launched'));
        } else {
            Inertia::flash('error', __('demos.update.flash.refused'));
        }

        return to_route('demos.show', $demo);
    }
}
