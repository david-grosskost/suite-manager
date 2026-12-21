<?php

namespace App\Actions\Clients\Creation;

use App\Actions\Clients\RefreshClientSnapshots;
use App\Enums\ClientRunStatus;
use App\Exceptions\ClientStepFailed;
use App\Http\Integrations\GitHub\Data\DispatchedRun;
use App\Http\Integrations\GitHub\Data\WorkflowJob;
use App\Http\Integrations\GitHub\Data\WorkflowRun;
use App\Http\Integrations\GitHub\Data\WorkflowStep;
use App\Http\Integrations\GitHub\GitHubConnector;
use App\Http\Integrations\GitHub\Requests\DispatchWorkflow;
use App\Http\Integrations\GitHub\Requests\GetWorkflowRun;
use App\Http\Integrations\GitHub\Requests\ListRunJobs;
use App\Models\Client;

/**
 * The step « promote »: « Passer en prod » (promote.yml) of the client's
 * repository, on the tag v1.0.0. Two jobs, each waiting for the approval of
 * the environment production (never given by the suite-manager): 1. deploy,
 * a fresh production; 2. promote, the demo taken over into it.
 *
 * A failure is relaunched only when it is safe: promote.yml refuses a
 * production already taken over (PROMOTED_AT, set by server.sh restore), and
 * a restore cut short may have left the production half done. Once the job
 * promote has reached its restore, the failure is left to an administrator.
 */
final class PromoteClient
{
    public const string WORKFLOW = 'promote.yml';

    /** The steps of the job promote from which the production may be touched. */
    private const array RESTORE_STEPS = ['Restore into', 'Smoke test'];

    public function __construct(
        private readonly GitHubConnector $github,
        private readonly RefreshClientSnapshots $refreshSnapshots,
    ) {}

    /**
     * True once the production is promoted; false while the run goes on.
     */
    public function handle(Client $client): bool
    {
        if ($client->promoted_at !== null) {
            return true;
        }

        if ($client->run_id !== null && $client->isRunInProgress()) {
            return $this->follow($client);
        }

        $this->launch($client);

        return false;
    }

    private function launch(Client $client): void
    {
        $demo = $client->demo;

        if ($demo === null) {
            throw new ClientStepFailed(__('clients.creation.errors.no_demo'));
        }

        $server = $demo->server;

        if (trim($server->ssh_host_key) === '') {
            throw new ClientStepFailed(__('clients.creation.errors.host_key', ['server' => $server->name]));
        }

        /** @var DispatchedRun $run */
        $run = $this->github->send(new DispatchWorkflow($client->gitHubRepository(), self::WORKFLOW, ReleaseClient::TAG, [
            // As the demo was named at its creation: promote.yml makes demo-<slug> of it.
            'demo' => $demo->slug,
            // The production's APP_SLUG (step settings), typed again as a person would.
            'confirm' => $client->slug,
            'demo_host' => $server->host,
            'demo_host_key' => trim($server->ssh_host_key),
        ]))->dto();

        $client->update([
            'run_id' => $run->id, 'run_url' => $run->htmlUrl, 'run_status' => ClientRunStatus::Queued,
            'promote_stage' => 1, 'retry_blocked' => false, 'pull_request_url' => null,
        ]);
    }

    private function follow(Client $client): bool
    {
        /** @var WorkflowRun $run */
        $run = $this->github->send(new GetWorkflowRun($client->gitHubRepository(), (int) $client->run_id))->dto();
        /** @var list<WorkflowJob> $jobs */
        $jobs = $this->github->send(new ListRunJobs($client->gitHubRepository(), (int) $client->run_id))->dto();

        $deploy = self::job($jobs, 'deploy');
        $promote = self::job($jobs, 'promote');
        $status = ClientRunStatus::of($run);

        $client->update([
            'run_status' => $status,
            'run_url' => $run->htmlUrl,
            'promote_stage' => $deploy !== null && $deploy->conclusion === 'success' ? 2 : 1,
        ]);

        if ($status->isInProgress()) {
            return false;
        }

        if ($status === ClientRunStatus::Success) {
            $client->update(['promoted_at' => now(), 'run_id' => null, 'run_status' => null, 'promote_stage' => null]);
            $client->demo?->update(['promoted_at' => now()]);
            // Its snapshot at once (this runs in the background): it shows in production.
            $this->refreshSnapshots->handle($client->repository);

            return true;
        }

        if ($promote !== null && self::reachedRestore($promote)) {
            $client->update(['retry_blocked' => true]);

            throw new ClientStepFailed(__('clients.creation.errors.promote_admin'));
        }

        // Before the restore: the production holds nothing of the client yet, promote.yml can run again.
        $client->update(['run_id' => null]);

        throw new ClientStepFailed(__('clients.creation.errors.promote_run', [
            'stage' => __('clients.creation.promote.stage_'.($client->promote_stage ?? 1)),
            'status' => $status->label(),
        ]));
    }

    /**
     * Its job, named « <job of promote.yml> / <job of the devkit's workflow> ».
     *
     * @param  list<WorkflowJob>  $jobs
     */
    private static function job(array $jobs, string $name): ?WorkflowJob
    {
        foreach ($jobs as $job) {
            if ($job->name === $name || str_starts_with($job->name, "{$name} /")) {
                return $job;
            }
        }

        return null;
    }

    private static function reachedRestore(WorkflowJob $job): bool
    {
        foreach ($job->steps as $step) {
            /** @var WorkflowStep $step */
            $started = $step->status === 'in_progress' || ($step->status === 'completed' && $step->conclusion !== 'skipped');

            foreach (self::RESTORE_STEPS as $name) {
                if ($started && str_starts_with($step->name, $name)) {
                    return true;
                }
            }
        }

        return false;
    }
}
