<?php

namespace App\Actions\Clients\Move;

use App\Actions\Clients\Creation\AuthorizeClientKey;
use App\Enums\ClientRunStatus;
use App\Exceptions\ClientMoveFailed;
use App\Http\Integrations\GitHub\Data\DispatchedRun;
use App\Http\Integrations\GitHub\Data\Repository;
use App\Http\Integrations\GitHub\Data\WorkflowRun;
use App\Http\Integrations\GitHub\GitHubConnector;
use App\Http\Integrations\GitHub\Requests\DispatchWorkflow;
use App\Http\Integrations\GitHub\Requests\GetWorkflowRun;
use App\Models\Client;
use App\Models\ClientMove;
use App\Models\Server;
use App\Support\Clients\DeployKeyPair;
use App\Support\Clients\KnownHosts;
use App\Support\GitHub\RepositorySettingsWriter;

/**
 * The step « key » of a move: the client's deploy key authorized on its new
 * servers by « Autoriser une clé » of the core, which waits for David's
 * approval (environment servers). Passed when every new server is already in
 * DEPLOY_KNOWN_HOSTS (the suite-manager adds a line only once the key is
 * there).
 *
 * The core needs the public key: the one recorded at the client's creation.
 * A client made by hand (none recorded) gets a new pair, sealed into
 * DEPLOY_SSH_KEY, and that key is authorized on every server of
 * DEPLOY_KNOWN_HOSTS as well, its old line replaced. « Relancer » after a
 * failed run sends the same public key again.
 */
final class AuthorizeMoveKey
{
    public function __construct(
        private readonly GitHubConnector $github,
        private readonly RepositorySettingsWriter $writer,
        private readonly ReadKnownHosts $readKnownHosts,
    ) {}

    /**
     * True once the key is authorized there; false while its run goes on.
     */
    public function handle(ClientMove $move): bool
    {
        if ($move->run_id !== null) {
            return $this->follow($move);
        }

        $knownHosts = $this->readKnownHosts->handle($move);
        $missing = $this->readKnownHosts->missing($move, $knownHosts);

        if ($missing === []) {
            return true;
        }

        $this->authorize($move, $knownHosts, $missing);

        return false;
    }

    private function follow(ClientMove $move): bool
    {
        /** @var WorkflowRun $run */
        $run = $this->github->send(new GetWorkflowRun(self::core(), (int) $move->run_id))->dto();
        $status = ClientRunStatus::of($run);
        $move->update(['run_status' => $status, 'run_url' => $run->htmlUrl]);

        if ($status->isInProgress()) {
            return false;
        }

        if ($status !== ClientRunStatus::Success) {
            // The servers are as they were (or the key is on some of them):
            // nothing changed for the client's instances.
            throw new ClientMoveFailed(__('clients.move.errors.key_run', ['status' => $status->label()]), retryable: true);
        }

        return true;
    }

    /**
     * @param  list<Server>  $missing
     */
    private function authorize(ClientMove $move, KnownHosts $knownHosts, array $missing): void
    {
        foreach ($missing as $server) {
            if (trim($server->ssh_host_key) === '') {
                throw new ClientMoveFailed(__('clients.creation.errors.host_key', ['server' => $server->name]), retryable: true);
            }
        }

        $publicKey = $move->deploy_public_key ?? Client::query()->where('repository', $move->repository)->value('deploy_public_key');
        $servers = $knownHosts->with($missing)->lines();

        if (! is_string($publicKey) || $publicKey === '') {
            $publicKey = $this->newKey($move);
        } elseif ($move->deploy_public_key === null) {
            // The client's own key, recorded at its creation: only the new servers.
            $servers = array_map(KnownHosts::lineOf(...), $missing);
        }

        /** @var DispatchedRun $run */
        $run = $this->github->send(new DispatchWorkflow(self::core(), AuthorizeClientKey::WORKFLOW, 'main', [
            'mode' => 'authorize',
            'repository' => $move->repository,
            'public_key' => $publicKey,
            'servers' => implode("\n", $servers),
        ]))->dto();

        $move->update(['run_id' => $run->id, 'run_url' => $run->htmlUrl, 'run_status' => ClientRunStatus::Queued]);
    }

    /**
     * A new pair: the private key sealed into DEPLOY_SSH_KEY and forgotten,
     * the public one kept with the move.
     */
    private function newKey(ClientMove $move): string
    {
        $key = DeployKeyPair::generate();

        try {
            $this->writer->secret($move->gitHubRepository(), AuthorizeClientKey::SECRET, $key->privateKey($move->repository));
        } finally {
            $key->forget();
        }

        $move->update(['deploy_public_key' => $key->publicKey()]);

        return $key->publicKey();
    }

    private static function core(): Repository
    {
        return Repository::ofPlatform(AuthorizeClientKey::CORE);
    }
}
