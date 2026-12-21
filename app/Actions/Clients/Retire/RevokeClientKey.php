<?php

namespace App\Actions\Clients\Retire;

use App\Actions\Clients\Creation\AuthorizeClientKey;
use App\Enums\ClientRunStatus;
use App\Exceptions\ClientRetirementFailed;
use App\Http\Integrations\GitHub\Data\DispatchedRun;
use App\Http\Integrations\GitHub\Data\Repository;
use App\Http\Integrations\GitHub\Data\WorkflowRun;
use App\Http\Integrations\GitHub\GitHubConnector;
use App\Http\Integrations\GitHub\Requests\DispatchWorkflow;
use App\Http\Integrations\GitHub\Requests\GetWorkflowRun;
use App\Models\ClientRetirement;
use App\Models\Server;
use App\Support\Clients\KnownHosts;

/**
 * The step « key » of a retirement: the client's deploy key removed from
 * every recorded server by « Autoriser une clé » of the core, mode revoke,
 * which waits for David's approval (environment servers). Only once the
 * servers step is over: the workflow there still needed the key. A server
 * without the key is not an error for the workflow.
 */
final class RevokeClientKey
{
    /**
     * At most this many servers per run (authorize-key.yml).
     */
    public const int MAX_SERVERS = 10;

    public function __construct(private readonly GitHubConnector $github) {}

    /**
     * True once the key is off the servers; false while its run goes on.
     */
    public function handle(ClientRetirement $retirement): bool
    {
        if ($retirement->key_revoked_at !== null) {
            return true;
        }

        if ($retirement->run_id !== null) {
            return $this->follow($retirement);
        }

        $servers = self::servers();

        if ($servers === []) {
            $retirement->update(['key_revoked_at' => now()]);

            return true;
        }

        /** @var DispatchedRun $run */
        $run = $this->github->send(new DispatchWorkflow(self::core(), AuthorizeClientKey::WORKFLOW, 'main', [
            'mode' => 'revoke',
            'repository' => $retirement->repository,
            'servers' => implode("\n", array_map(KnownHosts::lineOf(...), $servers)),
        ]))->dto();

        $retirement->update(['run_id' => $run->id, 'run_url' => $run->htmlUrl, 'run_status' => ClientRunStatus::Queued]);

        return false;
    }

    /**
     * Every recorded server with its host key (the workflow reaches no other).
     *
     * @return list<Server>
     */
    public static function servers(): array
    {
        return array_values(Server::query()->orderBy('name')->get()
            ->filter(fn (Server $server): bool => trim($server->ssh_host_key) !== '')
            ->take(self::MAX_SERVERS)
            ->all());
    }

    private function follow(ClientRetirement $retirement): bool
    {
        /** @var WorkflowRun $run */
        $run = $this->github->send(new GetWorkflowRun(self::core(), (int) $retirement->run_id))->dto();
        $status = ClientRunStatus::of($run);
        $retirement->update(['run_status' => $status, 'run_url' => $run->htmlUrl]);

        if ($status->isInProgress()) {
            return false;
        }

        if ($status !== ClientRunStatus::Success) {
            throw new ClientRetirementFailed(__('clients.retire.errors.key_run', ['status' => $status->label()]));
        }

        $retirement->update(['key_revoked_at' => now()]);

        return true;
    }

    private static function core(): Repository
    {
        return Repository::ofPlatform(AuthorizeClientKey::CORE);
    }
}
