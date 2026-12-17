<?php

namespace App\Actions\Clients;

use App\Enums\ClientRunStatus;
use App\Http\Integrations\GitHub\Data\WorkflowRun;
use App\Http\Integrations\GitHub\GitHubConnector;
use App\Http\Integrations\GitHub\Requests\GetWorkflowRun;
use App\Models\ClientRun;

/**
 * Reads where a client's run stands in GitHub and records it. Once it is
 * over, what the clients list read from GitHub is forgotten, so the new
 * version or state shows at once.
 */
final class RefreshClientRun
{
    public function __construct(
        private readonly GitHubConnector $github,
        private readonly RefreshClients $refreshClients,
    ) {}

    public function handle(ClientRun $clientRun): void
    {
        if ($clientRun->run_id === null || ! $clientRun->isInProgress()) {
            return;
        }

        /** @var WorkflowRun $run */
        $run = $this->github->send(new GetWorkflowRun($clientRun->gitHubRepository(), $clientRun->run_id))->dto();
        $status = ClientRunStatus::of($run);

        $clientRun->update([
            'status' => $status,
            'finished_at' => $status->isInProgress() ? null : now(),
        ]);

        if (! $status->isInProgress()) {
            $this->refreshClients->handle();
        }
    }
}
