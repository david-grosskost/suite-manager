<?php

namespace App\Http\Controllers;

use App\Actions\Clients\FindClient;
use App\Actions\Clients\Mail\ConfigureClientMail;
use App\Actions\Clients\Mail\ReadClientMail;
use App\Http\Requests\Clients\UpdateClientMailRequest;
use App\Support\Clients\ClientMailSettings;
use App\Support\Clients\ClientServers;
use App\Support\Clients\ClientState;
use App\Support\GitHub\GitHubFailure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Throwable;

/**
 * « Serveur d'envoi des e-mails » of a client's production (clients.mail):
 * its SMTP_* in GitHub, the password as a secret never sent back.
 */
final class ClientMailController extends Controller
{
    public function __construct(
        private readonly FindClient $findClient,
        private readonly ClientServers $servers,
    ) {}

    public function edit(string $slug, ReadClientMail $readMail): Response
    {
        $client = $this->client($slug);

        try {
            $settings = $readMail->handle($client)->toArray();
            $error = null;
        } catch (Throwable $exception) {
            $settings = (new ClientMailSettings)->toArray();
            $error = __('clients.show.load_error', ['reason' => GitHubFailure::reason($exception)]);
        }

        return Inertia::render('Clients/Mail', [
            'client' => ['slug' => $client->slug(), 'name' => $this->servers->row($client)->name(), 'repository' => $client->repository],
            'settings' => $settings,
            'loadError' => $error,
        ]);
    }

    public function update(string $slug, UpdateClientMailRequest $request, ReadClientMail $readMail, ConfigureClientMail $configureMail): RedirectResponse
    {
        $client = $this->client($slug);
        $settings = $request->settings();
        $password = $request->password();

        try {
            // A user needs a password: deploy.yml refuses a user without SMTP_PASSWORD.
            if ($settings->user !== null && $password === null && $readMail->handle($client)->passwordSetAt === null) {
                throw ValidationException::withMessages(['password' => __('clients.mail.errors.password')]);
            }

            $configureMail->handle($client, $settings, $password);
        } catch (ValidationException $exception) {
            throw $exception;
        } catch (Throwable $exception) {
            Inertia::flash('error', __('clients.mail.flash.failed', ['reason' => GitHubFailure::reason($exception)]));

            return back();
        }

        Inertia::flash('success', __('clients.mail.flash.saved'));

        return to_route('clients.show', $client->slug());
    }

    private function client(string $slug): ClientState
    {
        return $this->findClient->handle($slug) ?? abort(404);
    }
}
