<?php

namespace App\Http\Controllers;

use App\Actions\Demos\AddDemoExtensions;
use App\Http\Requests\Demos\AddDemoExtensionsRequest;
use App\Models\Demo;
use App\Models\User;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;

/**
 * « Ajouter des extensions » to a ready demo, then « Relancer » if it failed.
 */
final class DemoExtensionController extends Controller
{
    public function store(AddDemoExtensionsRequest $request, Demo $demo, #[CurrentUser] User $user, AddDemoExtensions $addExtensions): RedirectResponse
    {
        $this->launch($demo, $request->slugs(), $user, $addExtensions);

        return to_route('demos.show', $demo);
    }

    /**
     * The same extensions again, after a failure.
     */
    public function retry(Demo $demo, #[CurrentUser] User $user, AddDemoExtensions $addExtensions): RedirectResponse
    {
        Gate::authorize('retryExtensions', $demo);

        $this->launch($demo, $demo->pending_extensions ?? [], $user, $addExtensions);

        return to_route('demos.show', $demo);
    }

    /**
     * @param  list<string>  $slugs
     */
    private function launch(Demo $demo, array $slugs, User $user, AddDemoExtensions $addExtensions): void
    {
        if ($demo->server->isUnreachable()) {
            Inertia::flash('error', __('demos.extensions.flash.server_unreachable', ['server' => $demo->server->name]));

            return;
        }

        if ($addExtensions->handle($demo, $slugs, $user)) {
            Inertia::flash('success', __('demos.extensions.flash.launched'));
        } else {
            Inertia::flash('error', __('demos.extensions.flash.refused'));
        }
    }
}
