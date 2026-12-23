<?php

namespace App\Http\Controllers;

use App\Actions\Clients\FindClient;
use App\Actions\Clients\Standby\ConfigureClientStandby;
use App\Actions\Clients\Standby\ReadClientStandby;
use App\Enums\StandbySetting;
use App\Http\Requests\Clients\UpdateClientStandbyRequest;
use App\Support\Clients\ClientServers;
use App\Support\Clients\ClientStandbySettings;
use App\Support\Clients\ClientState;
use App\Support\GitHub\GitHubFailure;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;
use Saloon\Exceptions\Request\Statuses\NotFoundException;
use Throwable;

/**
 * « Réglage de la copie de secours » of a client's production
 * (clients.standby): its STANDBY_SETTING in GitHub.
 */
final class ClientStandbyController extends Controller
{
    public function __construct(
        private readonly FindClient $findClient,
        private readonly ClientServers $servers,
    ) {}

    public function edit(string $slug, ReadClientStandby $readStandby): Response
    {
        $client = $this->client($slug);

        try {
            $settings = $readStandby->handle($client);
            $error = null;
        } catch (Throwable $exception) {
            $settings = new ClientStandbySettings;
            $error = __('clients.show.load_error', ['reason' => GitHubFailure::reason($exception)]);
        }

        return Inertia::render('Clients/Standby', [
            'client' => ['slug' => $client->slug(), 'name' => $this->servers->row($client)->name(), 'repository' => $client->repository],
            'settings' => $settings->toArray(),
            'options' => array_map(fn (StandbySetting $setting): array => ['value' => $setting->value, 'label' => $setting->label()], StandbySetting::cases()),
            'loadError' => $error,
        ]);
    }

    public function update(string $slug, UpdateClientStandbyRequest $request, ConfigureClientStandby $configureStandby): RedirectResponse
    {
        $client = $this->client($slug);

        try {
            $configureStandby->handle($client, $request->setting());
        } catch (NotFoundException) {
            Inertia::flash('error', __('clients.standby.no_environment'));

            return back();
        } catch (Throwable $exception) {
            Inertia::flash('error', __('clients.standby.flash.failed', ['reason' => GitHubFailure::reason($exception)]));

            return back();
        }

        Inertia::flash('success', __('clients.standby.flash.saved'));

        return to_route('clients.show', $client->slug());
    }

    private function client(string $slug): ClientState
    {
        return $this->findClient->handle($slug) ?? abort(404);
    }
}
