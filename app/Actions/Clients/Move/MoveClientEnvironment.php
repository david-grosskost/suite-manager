<?php

namespace App\Actions\Clients\Move;

use App\Actions\Clients\RefreshClientSnapshots;
use App\Actions\GitHub\LaunchWorkflow;
use App\Enums\ClientAction;
use App\Enums\ClientRunStatus;
use App\Exceptions\ClientMoveFailed;
use App\Http\Integrations\GitHub\Data\WorkflowJob;
use App\Http\Integrations\GitHub\Data\WorkflowRun;
use App\Http\Integrations\GitHub\GitHubConnector;
use App\Http\Integrations\GitHub\Requests\GetEnvironmentVariable;
use App\Http\Integrations\GitHub\Requests\GetWorkflowRun;
use App\Http\Integrations\GitHub\Requests\ListRunJobs;
use App\Models\ClientMove;
use App\Models\ClientRun;
use App\Models\Server;
use App\Support\Clients\MoveRunOutcome;
use App\Support\GitHub\RepositorySettingsWriter;
use Saloon\Exceptions\Request\Statuses\NotFoundException;
use Throwable;

/**
 * The steps « production » and « staging » of a move: « Déménager »
 * (move.yml) launched in the client's repository on main, followed to its
 * end, then DEPLOY_HOST of that environment set to the new server (the
 * workflow never does) and the client's snapshot read again. Passed when
 * that instance does not move. Once the workflow succeeded, only DEPLOY_HOST
 * is written again: the move is never launched twice.
 */
final class MoveClientEnvironment
{
    public function __construct(
        private readonly GitHubConnector $github,
        private readonly LaunchWorkflow $launchWorkflow,
        private readonly RepositorySettingsWriter $writer,
        private readonly RefreshClientSnapshots $refreshSnapshots,
    ) {}

    /**
     * True once the instance is on its new server; false while its run goes on.
     */
    public function handle(ClientMove $move, string $environment): bool
    {
        $server = $move->destination($environment);

        if ($server === null) {
            return true;
        }

        if ($this->movedAt($move, $environment) === null) {
            if ($move->run_id === null) {
                $this->launch($move, $environment, $server);

                return false;
            }

            if (! $this->follow($move, $environment)) {
                return false;
            }
        }

        $this->writer->environmentVariable($move->gitHubRepository(), $environment, 'DEPLOY_HOST', $server->host);
        $this->refresh($move);

        return true;
    }

    private function launch(ClientMove $move, string $environment, Server $server): void
    {
        $slug = $this->appSlug($move, $environment);

        if ($environment === 'production') {
            $move->update(['production_slug' => $slug]);
        }

        $inputs = [
            'environment' => $environment,
            'confirm' => $slug,
            'server_host' => $server->host,
            // Public: a server's host key, as in known_hosts.
            'server_host_key' => trim($server->ssh_host_key),
        ];
        $run = $this->launchWorkflow->handle($move->gitHubRepository(), ClientAction::Move->workflow(), 'main', $inputs);

        ClientRun::query()->create([
            'repository' => $move->repository,
            'action' => ClientAction::Move,
            'environment' => $environment,
            'ref' => 'main',
            'inputs' => $inputs,
            'user_id' => $move->user_id,
            'run_id' => $run->id,
            'run_url' => $run->htmlUrl,
            'status' => ClientRunStatus::Queued,
        ]);
        $move->update(['run_id' => $run->id, 'run_url' => $run->htmlUrl, 'run_status' => ClientRunStatus::Queued]);
    }

    /**
     * True when the run succeeded; throws when it failed.
     */
    private function follow(ClientMove $move, string $environment): bool
    {
        /** @var WorkflowRun $run */
        $run = $this->github->send(new GetWorkflowRun($move->gitHubRepository(), (int) $move->run_id))->dto();
        $status = ClientRunStatus::of($run);
        $finishedAt = $status->isInProgress() ? null : now();

        $move->update(['run_status' => $status, 'run_url' => $run->htmlUrl]);
        ClientRun::query()->where('repository', $move->repository)->where('run_id', $move->run_id)
            ->update(['status' => $status, 'finished_at' => $finishedAt]);

        if ($status->isInProgress()) {
            return false;
        }

        if ($status !== ClientRunStatus::Success) {
            /** @var list<WorkflowJob> $jobs */
            $jobs = $this->github->send(new ListRunJobs($move->gitHubRepository(), (int) $move->run_id))->dto();
            $retryable = MoveRunOutcome::nothingChanged($jobs, $environment);
            $key = $retryable ? 'run_failed_before' : 'run_failed_after';

            throw new ClientMoveFailed(__("clients.move.errors.{$key}.{$environment}", ['status' => $status->label()]), $retryable);
        }

        $move->update([$environment === 'production' ? 'production_moved_at' : 'staging_moved_at' => now()]);

        return true;
    }

    private function movedAt(ClientMove $move, string $environment): mixed
    {
        return $environment === 'production' ? $move->production_moved_at : $move->staging_moved_at;
    }

    /**
     * APP_SLUG of the environment, as the workflow checks it (confirm).
     */
    private function appSlug(ClientMove $move, string $environment): string
    {
        try {
            /** @var string $slug */
            $slug = $this->github->send(new GetEnvironmentVariable($move->gitHubRepository(), $environment, 'APP_SLUG'))->dto();
        } catch (NotFoundException) {
            $slug = '';
        }

        if ($slug === '') {
            throw new ClientMoveFailed(__('clients.move.errors.no_slug', ['environment' => __("clients.environments.{$environment}")]), retryable: true);
        }

        return $slug;
    }

    /**
     * The client's page shows its new server at once; the scheduler reads it
     * again every 10 minutes anyway.
     */
    private function refresh(ClientMove $move): void
    {
        try {
            $this->refreshSnapshots->handle($move->repository);
        } catch (Throwable) {
            // Left to the next refresh: the move itself is done.
        }
    }
}
