<?php

namespace App\Actions\Clients\Creation;

use App\Enums\ClientRunStatus;
use App\Exceptions\ClientStepFailed;
use App\Http\Integrations\GitHub\Data\PullRequest;
use App\Http\Integrations\GitHub\Data\RepositoryRun;
use App\Http\Integrations\GitHub\GitHubConnector;
use App\Http\Integrations\GitHub\Requests\GetReleaseByTag;
use App\Http\Integrations\GitHub\Requests\ListPullRequests;
use App\Http\Integrations\GitHub\Requests\ListWorkflowRuns;
use App\Models\Client;
use Saloon\Exceptions\Request\Statuses\NotFoundException;

/**
 * The step « release »: the version 1.0.0, the client's first delivery
 * (initial-version of the template's release-please). Once chore/init is merged, the
 * client's « Release » workflow (release-please, as the App) opens the pull
 * request of the version 1.0.0; the suite-manager merges it once every check
 * is green, as chore/init (the first release only: docs/production.md). The
 * merge starts « Release » on main again, which creates the tag v1.0.0 and
 * its release, then builds, scans and publishes the image: the step waits for
 * that run to succeed and the release to exist.
 */
final class ReleaseClient
{
    public const string VERSION = '1.0.0';

    public const string TAG = 'v'.self::VERSION;

    public const string WORKFLOW = 'release.yml';

    /** The branches of release-please's pull requests: release-please--branches--main… */
    public const string BRANCH_PREFIX = 'release-please--';

    public function __construct(
        private readonly GitHubConnector $github,
        private readonly MergeWhenGreen $merge,
    ) {}

    /**
     * True once v1.0.0 is released and its image published; false while
     * GitHub works on it.
     */
    public function handle(Client $client): bool
    {
        if ($client->release_sha === null && ! $this->mergeReleasePullRequest($client)) {
            return false;
        }

        $run = $this->releaseRun($client);

        if ($run === null) {
            return false;
        }

        $status = ClientRunStatus::fromRun($run->status, $run->conclusion);
        $client->update(['run_status' => $status, 'run_url' => $run->htmlUrl]);

        if ($status->isInProgress()) {
            return false;
        }

        if ($status !== ClientRunStatus::Success) {
            throw new ClientStepFailed(__('clients.creation.errors.release_run', ['status' => $status->label()]));
        }

        if (! $this->released($client)) {
            throw new ClientStepFailed(__('clients.creation.errors.no_release', ['tag' => self::TAG]));
        }

        $client->update(['run_url' => null, 'run_status' => null]);

        return true;
    }

    /**
     * Merged now, or already: true once release_sha is known.
     */
    private function mergeReleasePullRequest(Client $client): bool
    {
        $pullRequest = $this->releasePullRequest($client);

        if ($pullRequest === null) {
            // Merged by a person: the release's run is then the last one on main.
            return $this->released($client);
        }

        // The first release only: any other version is left to a person.
        if (! str_contains($pullRequest->title, self::VERSION)) {
            throw new ClientStepFailed(__('clients.creation.errors.release_version', ['title' => $pullRequest->title, 'version' => self::VERSION]));
        }

        $sha = $this->merge->handle($client, $pullRequest, __('clients.creation.pulls.release'));

        if ($sha === null) {
            return false;
        }

        $client->update(['release_sha' => $sha]);

        return true;
    }

    private function releaseRun(Client $client): ?RepositoryRun
    {
        /** @var list<RepositoryRun> $runs */
        $runs = $this->github->send($client->release_sha !== null
            ? new ListWorkflowRuns($client->gitHubRepository(), self::WORKFLOW, headSha: $client->release_sha)
            : new ListWorkflowRuns($client->gitHubRepository(), self::WORKFLOW, branch: 'main'))->dto();

        return $runs[0] ?? null;
    }

    private function releasePullRequest(Client $client): ?PullRequest
    {
        /** @var list<PullRequest> $pullRequests */
        $pullRequests = $this->github->send(new ListPullRequests($client->gitHubRepository()))->dto();

        foreach ($pullRequests as $pullRequest) {
            if (str_starts_with($pullRequest->headRef, self::BRANCH_PREFIX)) {
                return $pullRequest;
            }
        }

        return null;
    }

    private function released(Client $client): bool
    {
        try {
            $this->github->send(new GetReleaseByTag($client->gitHubRepository(), self::TAG));

            return true;
        } catch (NotFoundException) {
            return false;
        }
    }
}
