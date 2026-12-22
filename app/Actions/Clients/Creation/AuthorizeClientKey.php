<?php

namespace App\Actions\Clients\Creation;

use App\Enums\ClientRunStatus;
use App\Exceptions\ClientStepFailed;
use App\Http\Integrations\GitHub\Data\DispatchedRun;
use App\Http\Integrations\GitHub\Data\Repository;
use App\Http\Integrations\GitHub\Data\WorkflowRun;
use App\Http\Integrations\GitHub\GitHubConnector;
use App\Http\Integrations\GitHub\Requests\DispatchWorkflow;
use App\Http\Integrations\GitHub\Requests\GetRepositorySecret;
use App\Http\Integrations\GitHub\Requests\GetWorkflowRun;
use App\Models\Client;
use App\Support\Clients\ClientRepositorySettings;
use App\Support\Clients\DeployKeyPair;
use App\Support\GitHub\RepositorySettingsWriter;
use Illuminate\Container\Attributes\Config;
use Saloon\Exceptions\Request\Statuses\NotFoundException;

/**
 * The step « key »: a deploy key of the client's own. The suite-manager makes
 * an Ed25519 pair and launches « Autoriser une clé » of the core with the
 * public key, which puts it on the servers once David approves (environment
 * servers). Only once that run succeeded is the private key sealed into the
 * client repository's secret DEPLOY_SSH_KEY: the key the workflows use always
 * opens the servers. Meanwhile the private key waits encrypted
 * (pending_deploy_key), erased as soon as the secret is written.
 *
 * Done when the run has succeeded and the secret is there. A run that failed
 * is not launched again by itself: « Relancer » makes a new pair, which
 * replaces the client's line on the servers.
 */
final class AuthorizeClientKey
{
    public const string CORE = 'suitecrm-core';

    public const string WORKFLOW = 'authorize-key.yml';

    public const string SECRET = 'DEPLOY_SSH_KEY';

    public function __construct(
        private readonly GitHubConnector $github,
        private readonly RepositorySettingsWriter $writer,
        #[Config('demos.domain')] private readonly string $domain,
    ) {}

    /**
     * True once the key is authorized; false while its run goes on (to read
     * again later).
     */
    public function handle(Client $client): bool
    {
        if ($client->key_authorized_at !== null && $this->secretExists($client)) {
            $client->update(['run_id' => null, 'run_url' => null, 'run_status' => null]);

            return true;
        }

        // Succeeded: its secret could not be written, tried again.
        if ($client->isRunInProgress() || ($client->run_id !== null && $client->run_status === ClientRunStatus::Success)) {
            return $this->follow($client);
        }

        $this->authorizeNewKey($client);

        return false;
    }

    private function follow(Client $client): bool
    {
        /** @var WorkflowRun $run */
        $run = $this->github->send(new GetWorkflowRun(self::core(), (int) $client->run_id))->dto();
        $status = ClientRunStatus::of($run);
        $client->update(['run_status' => $status, 'run_url' => $run->htmlUrl]);

        if ($status->isInProgress()) {
            return false;
        }

        if ($status !== ClientRunStatus::Success) {
            throw new ClientStepFailed(__('clients.creation.errors.key_run', ['status' => $status->label()]));
        }

        // The servers accept the key: now the workflows may use it. Written
        // before the run is forgotten, so an error of GitHub tries it again.
        if ($client->pending_deploy_key !== null) {
            $this->writer->secret($client->gitHubRepository(), self::SECRET, $client->pending_deploy_key);
        }

        $client->update(['key_authorized_at' => now(), 'pending_deploy_key' => null, 'run_id' => null, 'run_url' => null, 'run_status' => null]);

        return true;
    }

    private function authorizeNewKey(Client $client): void
    {
        // Read first: a server without its host key fails before any key is made.
        $servers = (new ClientRepositorySettings($client, $this->domain))->knownHosts();
        $key = DeployKeyPair::generate();

        try {
            $client->update([
                'deploy_public_key' => $key->publicKey(),
                'pending_deploy_key' => $key->privateKey($client->repository),
                'key_authorized_at' => null,
                // The last run was for the key this one replaces.
                'run_id' => null, 'run_url' => null, 'run_status' => null,
            ]);
        } finally {
            $key->forget();
        }

        /** @var DispatchedRun $run */
        $run = $this->github->send(new DispatchWorkflow(self::core(), self::WORKFLOW, 'main', [
            'mode' => 'authorize',
            'repository' => $client->repository,
            'public_key' => $key->publicKey(),
            'servers' => $servers,
        ]))->dto();

        $client->update(['run_id' => $run->id, 'run_url' => $run->htmlUrl, 'run_status' => ClientRunStatus::Queued]);
    }

    private function secretExists(Client $client): bool
    {
        try {
            $this->github->send(new GetRepositorySecret($client->gitHubRepository(), self::SECRET));

            return true;
        } catch (NotFoundException) {
            return false;
        }
    }

    private static function core(): Repository
    {
        return Repository::ofPlatform(self::CORE);
    }
}
