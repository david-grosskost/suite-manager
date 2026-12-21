<?php

namespace App\Http\Controllers;

use App\Actions\Demos\CountDemosInProgress;
use App\Actions\Demos\CreateDemo;
use App\Actions\Demos\DeleteDemo;
use App\Actions\Demos\ForgetDemo;
use App\Actions\Demos\LaunchDemo;
use App\Actions\Demos\ListDemos;
use App\Actions\Demos\OpenDemoDatabase;
use App\Actions\Demos\RenewProspectPassword;
use App\Actions\Demos\RevealMailboxPassword;
use App\Exceptions\LogoNotPublished;
use App\Http\Requests\Demos\DemoListRequest;
use App\Http\Requests\Demos\StoreDemoRequest;
use App\Http\Resources\DemoResource;
use App\Http\Resources\ExtensionOptionResource;
use App\Models\Demo;
use App\Models\Server;
use App\Models\User;
use App\Support\LocalInstall;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use RuntimeException;

/**
 * The demos created for prospects.
 */
final class DemoController extends Controller
{
    /**
     * The demos list page: its rows come from data(), page by page.
     */
    public function index(#[CurrentUser] User $user, CountDemosInProgress $countDemosInProgress): Response
    {
        Gate::authorize('viewAny', Demo::class);

        return Inertia::render('Demos/Index', [
            'inProgress' => $countDemosInProgress->handle($user),
        ]);
    }

    /**
     * One page of the demos list (DataTables, sorted and searched on the server).
     */
    public function data(DemoListRequest $request, #[CurrentUser] User $user, ListDemos $listDemos): JsonResponse
    {
        Gate::authorize('viewAny', Demo::class);

        $list = $listDemos->handle(
            $user,
            $request->searchWords(),
            $request->orderings(),
            $request->offset(),
            $request->limit(),
        );

        return $request->respond($list['total'], $list['filtered'], DemoResource::collection($list['demos']));
    }

    /**
     * The form creating a demo.
     */
    public function create(): Response
    {
        Gate::authorize('create', Demo::class);

        return Inertia::render('Demos/Create', [
            'domain' => config()->string('demos.domain'),
            'acceptsLogo' => config()->boolean('demos.logos'),
            'servers' => Server::query()
                ->where('hosts_demos', true)
                ->with('hostingProvider')
                ->orderBy('name')
                ->get()
                ->map(fn (Server $server): array => [
                    'id' => $server->id,
                    'name' => $server->name,
                    'provider' => $server->hostingProvider->name,
                    // Listed but not offered: a demo there would fail after minutes.
                    'unreachable' => $server->isUnreachable(),
                    'unreachable_since' => $server->isUnreachable()
                        ? $server->reachability_changed_at?->toIso8601String()
                        : null,
                ]),
            // Those set « par défaut » are ticked from the start.
            'extensions' => ExtensionOptionResource::offered(),
        ]);
    }

    /**
     * Record the demo and launch its creation.
     */
    public function store(StoreDemoRequest $request, #[CurrentUser] User $user, CreateDemo $createDemo, LaunchDemo $launchDemo): RedirectResponse
    {
        try {
            $demo = $createDemo->handle($user, $request->details(), $request->logo());
        } catch (LogoNotPublished $exception) {
            report($exception);

            throw ValidationException::withMessages(['logo' => __('demos.errors.logo_not_published')]);
        }

        return $this->launch($demo, $launchDemo);
    }

    /**
     * Follow the creation of a demo.
     */
    public function show(Demo $demo, #[CurrentUser] User $user): Response
    {
        Gate::authorize('view', $demo);

        return Inertia::render('Demos/Show', [
            'demo' => new DemoResource($demo->load('server')),
            // « Ajouter des extensions »: the catalogue, those it has shown as installed.
            'extensionOptions' => fn () => $user->can('addExtensions', $demo)
                ? ExtensionOptionResource::offered()
                : [],
            // « Installer en local »: the command, for a ready demo.
            'localInstall' => fn (): ?array => $user->can('installLocally', $demo) ? LocalInstall::forDemo($demo) : null,
        ]);
    }

    /**
     * Launch again a creation that failed.
     */
    public function retry(Demo $demo, LaunchDemo $launchDemo): RedirectResponse
    {
        Gate::authorize('retry', $demo);

        // GitHub would wait minutes for a server that does not answer.
        if ($demo->server->isUnreachable()) {
            Inertia::flash('error', __('demos.flash.server_unreachable', ['server' => $demo->server->name]));

            return to_route('demos.show', $demo);
        }

        return $this->launch($demo, $launchDemo);
    }

    /**
     * Give the prospect a new single-use password: shown once, like at the
     * creation, while configure-demo.yml sets it on the demo.
     */
    public function renewProspectPassword(Demo $demo, RenewProspectPassword $renewPassword): RedirectResponse
    {
        Gate::authorize('renewProspectPassword', $demo);

        $password = $renewPassword->handle($demo);

        if ($password === null) {
            Inertia::flash('error', __('demos.flash.configuration_refused'));
        } else {
            Inertia::flash('prospect_password', $password);
        }

        return to_route('demos.show', $demo);
    }

    /**
     * The password of the demo's mailbox, asked by the page when someone
     * shows or copies it: never sent with the page itself.
     */
    public function mailboxPassword(Demo $demo, #[CurrentUser] User $user, RevealMailboxPassword $revealPassword): JsonResponse
    {
        Gate::authorize('viewMailbox', $demo);

        $password = $revealPassword->handle($demo, $user);

        abort_if($password === null, 404);

        return response()->json(['password' => $password])
            ->header('Cache-Control', 'no-store');
    }

    /**
     * Open the demo's phpMyAdmin, signed in: a link signed now, valid one
     * minute and once. The page opens this route in a new tab.
     */
    public function openDatabase(Demo $demo, #[CurrentUser] User $user, OpenDemoDatabase $openDatabase): RedirectResponse
    {
        Gate::authorize('openDatabase', $demo);

        try {
            return redirect()->away($openDatabase->handle($demo, $user));
        } catch (RuntimeException $exception) {
            Inertia::flash('error', $exception->getMessage());

            return to_route('demos.show', $demo);
        }
    }

    /**
     * Launch the deletion: the demo stays in the list until it is done.
     */
    public function destroy(Demo $demo, DeleteDemo $deleteDemo): RedirectResponse
    {
        Gate::authorize('delete', $demo);

        if ($deleteDemo->handle($demo)) {
            Inertia::flash('success', __('demos.flash.deleting', ['name' => $demo->client_name]));
        } else {
            Inertia::flash('error', __('demos.flash.deletion_refused', ['name' => $demo->client_name]));
        }

        return to_route('demos.index');
    }

    /**
     * Take a missing demo off the list: it no longer exists anywhere.
     */
    public function forget(Demo $demo, ForgetDemo $forgetDemo): RedirectResponse
    {
        Gate::authorize('forget', $demo);

        $forgetDemo->handle($demo);

        Inertia::flash('success', __('demos.flash.forgotten', ['name' => $demo->client_name]));

        return to_route('demos.index');
    }

    /**
     * Launch, then show the progress. The password goes with this one answer
     * (flash data): reloading the page no longer shows it.
     */
    private function launch(Demo $demo, LaunchDemo $launchDemo): RedirectResponse
    {
        $password = $launchDemo->handle($demo);

        if ($password !== null) {
            Inertia::flash('prospect_password', $password);
        }

        return to_route('demos.show', $demo);
    }
}
