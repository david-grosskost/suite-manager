<?php

namespace App\Actions\Clients\Scan;

use App\Enums\ClientRunStatus;
use App\Enums\ClientScanStatus;
use App\Exceptions\ClientScanUnreadable;
use App\Http\Integrations\GitHub\Data\WorkflowRun;
use App\Http\Integrations\GitHub\GitHubConnector;
use App\Http\Integrations\GitHub\Requests\GetWorkflowRun;
use App\Models\ClientScan;

/**
 * Reads where a scan stands in GitHub and, once its run is over, records its
 * verdict. The report gives it, not the run: scan.yml fails its run on a
 * critical vulnerability.
 */
final class RefreshClientScan
{
    public function __construct(
        private readonly GitHubConnector $github,
        private readonly ReadScanReport $readReport,
        private readonly NotifyNewVulnerabilities $notify,
    ) {}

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

        if ($status === ClientRunStatus::Cancelled) {
            $scan->finish(ClientScanStatus::Lost);

            return;
        }

        try {
            $report = $this->readReport->handle($scan);
        } catch (ClientScanUnreadable $exception) {
            $scan->finish(ClientScanStatus::Failed, ['failure' => $exception->failure]);

            return;
        }

        $ended = $scan->finish(
            $report->critical === [] ? ClientScanStatus::Clean : ClientScanStatus::Critical,
            ['critical_count' => count($report->critical), 'report' => $report->toArray()],
        );

        if ($ended) {
            $this->notify->handle($scan);
        }
    }
}
