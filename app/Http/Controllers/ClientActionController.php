<?php

namespace App\Http\Controllers;

use App\Actions\Clients\DeployClientVersion;
use App\Actions\Clients\FindClient;
use App\Actions\Clients\InstallClientExtensions;
use App\Actions\Clients\ListClientReleases;
use App\Actions\Clients\PrepareClientStaging;
use App\Enums\DemoExtension;
use App\Exceptions\ClientBusy;
use App\Http\Integrations\GitHub\Data\Release;
use App\Http\Requests\Clients\DeployClientRequest;
use App\Http\Requests\Clients\InstallExtensionsRequest;
use App\Http\Requests\Clients\PrepareStagingRequest;
use App\Models\ClientRun;
use App\Models\User;
use App\Support\Clients\ClientState;
use App\Support\GitHub\GitHubFailure;
use Closure;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;
use Throwable;

/**
 * The actions on a client (deploy a version, prepare the staging, install
 * extensions): a form each, then the workflow launched in the client's
 * repository and followed on the client's page. Approvals stay in GitHub.
 * Permissions: route middleware.
 */
final class ClientActionController extends Controller
{
    public function __construct(private readonly FindClient $findClient) {}

    /**
     * The deployment form: a released version, production or staging.
     */
    public function createDeploy(string $slug, ListClientReleases $listReleases): Response
    {
        $client = $this->client($slug);

        try {
            $tags = array_map(fn (Release $release): string => $release->tag, $listReleases->handle($client));
            $error = null;
        } catch (Throwable $exception) {
            $tags = [];
            $error = __('clients.show.load_error', ['reason' => GitHubFailure::reason($exception)]);
        }

        return Inertia::render('Clients/Deploy', [
            ...$this->formProps($client),
            'tags' => $tags,
            'loadError' => $error,
        ]);
    }

    public function deploy(string $slug, DeployClientRequest $request, DeployClientVersion $deploy): RedirectResponse
    {
        $client = $this->client($slug);

        return $this->launch($client, fn (User $user): ClientRun => $deploy->handle($client, $request->tag(), $request->environment(), $user), $request->user());
    }

    /**
     * The staging form: copy the production or not, extensions to try.
     */
    public function createStaging(string $slug): Response
    {
        return Inertia::render('Clients/Staging', $this->formProps($this->client($slug)));
    }

    public function staging(string $slug, PrepareStagingRequest $request, PrepareClientStaging $prepare): RedirectResponse
    {
        $client = $this->client($slug);

        return $this->launch($client, fn (User $user): ClientRun => $prepare->handle($client, $request->refresh(), $request->extensionNames(), $user), $request->user());
    }

    /**
     * The extensions form: production or staging, the extensions.
     */
    public function createExtensions(string $slug): Response
    {
        return Inertia::render('Clients/Extensions', $this->formProps($this->client($slug)));
    }

    public function extensions(string $slug, InstallExtensionsRequest $request, InstallClientExtensions $install): RedirectResponse
    {
        $client = $this->client($slug);

        return $this->launch($client, fn (User $user): ClientRun => $install->handle($client, $request->environment(), $request->extensionNames(), $user), $request->user());
    }

    /**
     * What every action form shows: the client and the known extensions.
     *
     * @return array{client: array{slug: string, repository: string}, knownExtensions: list<array{value: string, label: string, description: string}>}
     */
    private function formProps(ClientState $client): array
    {
        return [
            'client' => ['slug' => $client->slug(), 'repository' => $client->repository],
            'knownExtensions' => array_map(fn (DemoExtension $extension): array => [
                'value' => $extension->value,
                'label' => $extension->label(),
                'description' => $extension->description(),
            ], DemoExtension::cases()),
        ];
    }

    /**
     * Launch, then back to the client's page, where the run is followed.
     *
     * @param  Closure(User): ClientRun  $start
     */
    private function launch(ClientState $client, Closure $start, mixed $user): RedirectResponse
    {
        abort_unless($user instanceof User, 403);

        try {
            $start($user);
        } catch (ClientBusy) {
            Inertia::flash('error', __('clients.errors.busy'));

            return back();
        } catch (Throwable $exception) {
            Inertia::flash('error', __('clients.flash.launch_failed', ['reason' => GitHubFailure::reason($exception)]));

            return back();
        }

        Inertia::flash('success', __('clients.flash.launched'));

        return to_route('clients.show', $client->slug());
    }

    private function client(string $slug): ClientState
    {
        return $this->findClient->handle($slug) ?? abort(404);
    }
}
