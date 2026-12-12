<?php

namespace App\Http\Controllers;

use App\Actions\Demos\CreateDemo;
use App\Actions\Demos\LaunchDemo;
use App\Enums\DemoExtension;
use App\Exceptions\LogoNotPublished;
use App\Http\Requests\Demos\StoreDemoRequest;
use App\Http\Resources\DemoResource;
use App\Models\Demo;
use App\Models\Server;
use App\Models\User;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The demos created for prospects.
 */
final class DemoController extends Controller
{
    /**
     * The form creating a demo.
     */
    public function create(): Response
    {
        Gate::authorize('create', Demo::class);

        return Inertia::render('Demos/Create', [
            'domain' => config()->string('demos.domain'),
            'servers' => Server::query()
                ->where('hosts_demos', true)
                ->whereNull('retired_at')
                ->with('hostingProvider')
                ->orderBy('name')
                ->get()
                ->map(fn (Server $server): array => [
                    'id' => $server->id,
                    'name' => $server->name,
                    'provider' => $server->hostingProvider->name,
                ]),
            'extensions' => array_map(fn (DemoExtension $extension): array => [
                'value' => $extension->value,
                'label' => $extension->label(),
                'description' => $extension->description(),
                'requires' => $extension->requires()?->value,
            ], DemoExtension::cases()),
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
    public function show(Demo $demo): Response
    {
        Gate::authorize('view', $demo);

        return Inertia::render('Demos/Show', [
            'demo' => new DemoResource($demo->load(['server', 'creator'])),
        ]);
    }

    /**
     * Launch again a creation that failed.
     */
    public function retry(Demo $demo, LaunchDemo $launchDemo): RedirectResponse
    {
        Gate::authorize('retry', $demo);

        return $this->launch($demo, $launchDemo);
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
