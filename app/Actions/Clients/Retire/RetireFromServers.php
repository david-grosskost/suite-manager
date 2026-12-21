<?php

namespace App\Actions\Clients\Retire;

use App\Actions\GitHub\LaunchWorkflow;
use App\Enums\ClientAction;
use App\Enums\ClientRunStatus;
use App\Exceptions\ClientRetirementFailed;
use App\Http\Integrations\GitHub\Data\WorkflowRun;
use App\Http\Integrations\GitHub\GitHubConnector;
use App\Http\Integrations\GitHub\Requests\GetEnvironmentVariable;
use App\Http\Integrations\GitHub\Requests\GetRepository;
use App\Http\Integrations\GitHub\Requests\GetWorkflowRun;
use App\Http\Integrations\GitHub\Requests\ListDeployments;
use App\Models\ClientRetirement;
use App\Models\ClientRun;
use Saloon\Exceptions\Request\Statuses\NotFoundException;

/**
 * The step « servers » of a retirement: « Retirer le client » (retire.yml of
 * the devkit) launched in the client's repository on main, then followed
 * through the approval of the production to its end. It removes the staging,
 * the production, an old moved copy, their addresses and, when asked, their
 * backups. Never launched twice: once it succeeded, the step is passed.
 *
 * Passed without a run when nothing was ever deployed (no deployment of
 * production or staging in GitHub: a creation that stopped early), and when
 * the repository is gone: then what may be on the servers is left to do by
 * hand, and the page says so.
 */
final class RetireFromServers
{
    public function __construct(
        private readonly GitHubConnector $github,
        private readonly LaunchWorkflow $launchWorkflow,
    ) {}

    /**
     * True once the servers are done with; false while its run goes on.
     */
    public function handle(ClientRetirement $retirement): bool
    {
        if ($retirement->servers_outcome !== null) {
            return true;
        }

        if ($retirement->run_id !== null) {
            return $this->follow($retirement);
        }

        if (! $this->repositoryExists($retirement)) {
            $retirement->update(['servers_outcome' => ClientRetirement::SERVERS_MANUAL]);

            return true;
        }

        if (! $this->everDeployed($retirement)) {
            $retirement->update(['servers_outcome' => ClientRetirement::SERVERS_NOTHING]);

            return true;
        }

        $this->launch($retirement);

        return false;
    }

    private function repositoryExists(ClientRetirement $retirement): bool
    {
        try {
            $this->github->send(new GetRepository($retirement->gitHubRepository()));
        } catch (NotFoundException) {
            return false;
        }

        return true;
    }

    /**
     * Whether a deployment of the production or the staging was ever made.
     */
    private function everDeployed(ClientRetirement $retirement): bool
    {
        foreach (['production', 'staging'] as $environment) {
            if ($this->github->send(new ListDeployments($retirement->gitHubRepository(), $environment, 1))->dto() !== []) {
                return true;
            }
        }

        return false;
    }

    private function launch(ClientRetirement $retirement): void
    {
        $inputs = [
            'confirm' => $this->productionSlug($retirement),
            'forget_backups' => $retirement->forget_backups ? 'true' : 'false',
        ];

        try {
            $run = $this->launchWorkflow->handle($retirement->gitHubRepository(), ClientAction::Retire->workflow(), 'main', $inputs);
        } catch (NotFoundException) {
            throw new ClientRetirementFailed(__('clients.retire.errors.no_workflow'));
        }

        ClientRun::query()->create([
            'repository' => $retirement->repository,
            'action' => ClientAction::Retire,
            'environment' => 'production',
            'ref' => 'main',
            'inputs' => $inputs,
            'user_id' => $retirement->user_id,
            'run_id' => $run->id,
            'run_url' => $run->htmlUrl,
            'status' => ClientRunStatus::Queued,
        ]);
        $retirement->update(['run_id' => $run->id, 'run_url' => $run->htmlUrl, 'run_status' => ClientRunStatus::Queued]);
    }

    /**
     * True when the run succeeded; throws when it failed: each of its steps
     * runs again without harm, « Relancer » launches it again.
     */
    private function follow(ClientRetirement $retirement): bool
    {
        /** @var WorkflowRun $run */
        $run = $this->github->send(new GetWorkflowRun($retirement->gitHubRepository(), (int) $retirement->run_id))->dto();
        $status = ClientRunStatus::of($run);

        $retirement->update(['run_status' => $status, 'run_url' => $run->htmlUrl]);
        ClientRun::query()->where('repository', $retirement->repository)->where('run_id', $retirement->run_id)
            ->update(['status' => $status, 'finished_at' => $status->isInProgress() ? null : now()]);

        if ($status->isInProgress()) {
            return false;
        }

        if ($status !== ClientRunStatus::Success) {
            throw new ClientRetirementFailed(__('clients.retire.errors.servers_run', ['status' => $status->label()]));
        }

        $retirement->update(['servers_outcome' => ClientRetirement::SERVERS_DONE]);

        return true;
    }

    /**
     * APP_SLUG of the production, as the workflow checks it (confirm); the
     * client's slug when the environment has none.
     */
    private function productionSlug(ClientRetirement $retirement): string
    {
        try {
            /** @var string $slug */
            $slug = $this->github->send(new GetEnvironmentVariable($retirement->gitHubRepository(), 'production', 'APP_SLUG'))->dto();
        } catch (NotFoundException) {
            $slug = '';
        }

        return $slug === '' ? $retirement->slug : $slug;
    }
}
