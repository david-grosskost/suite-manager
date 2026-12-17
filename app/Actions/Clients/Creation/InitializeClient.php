<?php

namespace App\Actions\Clients\Creation;

use App\Actions\GitHub\ReadCommitChecks;
use App\Enums\AutoMergeOutcome;
use App\Enums\ClientRunStatus;
use App\Enums\DemoExtension;
use App\Exceptions\ClientStepFailed;
use App\Http\Integrations\GitHub\Data\DispatchedRun;
use App\Http\Integrations\GitHub\Data\PullRequest;
use App\Http\Integrations\GitHub\Data\WorkflowRun;
use App\Http\Integrations\GitHub\GitHubConnector;
use App\Http\Integrations\GitHub\Requests\DispatchWorkflow;
use App\Http\Integrations\GitHub\Requests\GetFileContent;
use App\Http\Integrations\GitHub\Requests\GetPullRequest;
use App\Http\Integrations\GitHub\Requests\GetWorkflowRun;
use App\Http\Integrations\GitHub\Requests\ListPullRequests;
use App\Http\Integrations\GitHub\Requests\MergePullRequest;
use App\Models\Client;
use Illuminate\Support\Facades\Storage;

/**
 * The step « init »: « Initialiser le client » (init.yml) in the client's
 * repository opens the pull request chore/init with its name, extensions and
 * logo; once every check of it is green, the suite-manager merges it (squash).
 * The one pull request it merges without a person (docs/production.md): it
 * comes from the template, made by the suite-manager itself. A red check
 * leaves it open; « Relancer » reads its checks again.
 *
 * Done when main is initialized: APP_SLUG in its .env is no longer
 * client-template, which only the merge brings.
 */
final class InitializeClient
{
    public const string WORKFLOW = 'init.yml';

    public const string BRANCH = 'chore/init';

    public const string TEMPLATE_SLUG = 'client-template';

    public function __construct(
        private readonly GitHubConnector $github,
        private readonly ReadCommitChecks $readChecks,
    ) {}

    /**
     * True once main is initialized; false while the run or the checks go on.
     */
    public function handle(Client $client): bool
    {
        if ($this->isInitialized($client)) {
            $client->update(['run_id' => null, 'run_url' => null, 'run_status' => null]);

            return true;
        }

        $pullRequest = $this->openPullRequest($client);

        if ($pullRequest !== null) {
            return $this->mergeWhenGreen($client, $pullRequest);
        }

        if ($client->isRunInProgress() || $client->run_status === ClientRunStatus::Success) {
            return $this->follow($client);
        }

        $this->launch($client);

        return false;
    }

    /**
     * The extensions of the demo: the core's own (upstream-fixes,
     * french-locale) are installed everywhere and never in DemoExtension.
     */
    public function extensions(Client $client): string
    {
        $extensions = $client->demo?->extensions->map(fn (DemoExtension $extension): string => $extension->value)->all() ?? [];

        return implode(' ', $extensions);
    }

    /**
     * The demo's logo, while its file is still published.
     */
    public function logoUrl(Client $client): string
    {
        $url = $client->demo?->logo_url;

        if ($url === null || ! Storage::disk('public')->exists('logos/'.basename($url))) {
            return '';
        }

        return $url;
    }

    private function follow(Client $client): bool
    {
        /** @var WorkflowRun $run */
        $run = $this->github->send(new GetWorkflowRun($client->gitHubRepository(), (int) $client->run_id))->dto();
        $status = ClientRunStatus::of($run);
        $client->update(['run_status' => $status, 'run_url' => $run->htmlUrl]);

        if ($status->isInProgress()) {
            return false;
        }

        // Launched again by « Relancer »: init.yml refuses a repository already initialized.
        $client->update(['run_id' => null]);

        if ($status === ClientRunStatus::Success) {
            throw new ClientStepFailed(__('clients.creation.errors.no_pull_request', ['branch' => self::BRANCH]));
        }

        throw new ClientStepFailed(__('clients.creation.errors.init_run', ['status' => $status->label()]));
    }

    private function launch(Client $client): void
    {
        /** @var DispatchedRun $run */
        $run = $this->github->send(new DispatchWorkflow($client->gitHubRepository(), self::WORKFLOW, 'main', [
            'client' => $client->name,
            'extensions' => $this->extensions($client),
            'logo_url' => $this->logoUrl($client),
        ]))->dto();

        $client->update([
            'run_id' => $run->id, 'run_url' => $run->htmlUrl, 'run_status' => ClientRunStatus::Queued, 'pull_request_url' => null,
        ]);
    }

    private function mergeWhenGreen(Client $client, PullRequest $listed): bool
    {
        // Read again: its mergeable state, and the commit the checks are read on.
        /** @var PullRequest $pullRequest */
        $pullRequest = $this->github->send(new GetPullRequest($client->gitHubRepository(), $listed->number))->dto();
        $client->update(['pull_request_url' => $pullRequest->htmlUrl, 'run_id' => null, 'run_status' => null]);

        $checks = $this->readChecks->handle($client->gitHubRepository(), $pullRequest->headSha);

        if ($checks !== null && $checks[0] === AutoMergeOutcome::ChecksFailed) {
            throw new ClientStepFailed(__('clients.creation.errors.checks', ['checks' => $checks[1]]));
        }

        if ($pullRequest->mergeableState === 'dirty') {
            throw new ClientStepFailed(__('clients.creation.errors.conflict'));
        }

        if ($checks !== null || $pullRequest->mergeableState !== 'clean') {
            return false;
        }

        // Names the commit checked: GitHub refuses the merge if a newer one arrived.
        $this->github->send(new MergePullRequest($client->gitHubRepository(), $pullRequest->number, $pullRequest->headSha));
        $client->update(['run_url' => null]);

        return true;
    }

    private function openPullRequest(Client $client): ?PullRequest
    {
        /** @var list<PullRequest> $pullRequests */
        $pullRequests = $this->github->send(new ListPullRequests($client->gitHubRepository(), 1, self::BRANCH))->dto();

        return $pullRequests[0] ?? null;
    }

    private function isInitialized(Client $client): bool
    {
        /** @var string $env */
        $env = $this->github->send(new GetFileContent($client->gitHubRepository(), '.env'))->dto();

        return preg_match('/^APP_SLUG=(.*)$/m', $env, $matches) === 1 && trim($matches[1]) !== self::TEMPLATE_SLUG;
    }
}
