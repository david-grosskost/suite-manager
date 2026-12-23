<?php

namespace App\Actions\Clients\Scan;

use App\Enums\ClientRunStatus;
use App\Enums\ClientScanStatus;
use App\Http\Integrations\GitHub\Data\WorkflowRun;
use App\Http\Integrations\GitHub\GitHubConnector;
use App\Http\Integrations\GitHub\Requests\GetWorkflowRun;
use App\Models\ClientScan;

/**
 * Reads where a scan stands in GitHub and, once its run is over, records its
 * verdict.
 */
final class RefreshClientScan
{
    public function __construct(private readonly GitHubConnector $github) {}

    public function handle(ClientScan $scan): void
    {
        if ($scan->run_id === null || ! $scan->isRunning()) {
            return;
        }

        /** @var WorkflowRun $run */
        $run = $this->github->send(new GetWorkflowRun($scan->gitHubRepository(), $scan->run_id))->dto();
        $status = ClientRunStatus::of($run);

        if ($status->isInProgress()) {
            return;
        }

        $scan->finish($status === ClientRunStatus::Cancelled ? ClientScanStatus::Lost : ClientScanStatus::Failed);
    }
}
