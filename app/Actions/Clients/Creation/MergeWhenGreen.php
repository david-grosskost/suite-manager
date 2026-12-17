<?php

namespace App\Actions\Clients\Creation;

use App\Actions\GitHub\ReadCommitChecks;
use App\Enums\AutoMergeOutcome;
use App\Exceptions\ClientStepFailed;
use App\Http\Integrations\GitHub\Data\PullRequest;
use App\Http\Integrations\GitHub\GitHubConnector;
use App\Http\Integrations\GitHub\Requests\GetPullRequest;
use App\Http\Integrations\GitHub\Requests\MergePullRequest;
use App\Models\Client;

/**
 * Merges, during a client's creation, a pull request the suite-manager
 * started itself (chore/init, then the first release: docs/production.md)
 * once every check of its last commit is green; squash, naming the commit
 * checked. A red check or a conflict leaves it open, the step in failure.
 */
final class MergeWhenGreen
{
    public function __construct(
        private readonly GitHubConnector $github,
        private readonly ReadCommitChecks $readChecks,
    ) {}

    /**
     * The commit the merge made; null while its checks still run.
     *
     * @param  string  $label  which pull request, for the messages (« d’initialisation »)
     */
    public function handle(Client $client, PullRequest $listed, string $label): ?string
    {
        // Read again: its mergeable state, and the commit the checks are read on.
        /** @var PullRequest $pullRequest */
        $pullRequest = $this->github->send(new GetPullRequest($client->gitHubRepository(), $listed->number))->dto();
        $client->update(['pull_request_url' => $pullRequest->htmlUrl, 'run_id' => null, 'run_url' => null, 'run_status' => null]);

        $checks = $this->readChecks->handle($client->gitHubRepository(), $pullRequest->headSha);

        if ($checks !== null && $checks[0] === AutoMergeOutcome::ChecksFailed) {
            throw new ClientStepFailed(__('clients.creation.errors.checks', ['pull' => $label, 'checks' => $checks[1]]));
        }

        if ($pullRequest->mergeableState === 'dirty') {
            throw new ClientStepFailed(__('clients.creation.errors.conflict', ['pull' => $label]));
        }

        if ($checks !== null || $pullRequest->mergeableState !== 'clean') {
            return null;
        }

        /** @var string */
        return $this->github->send(new MergePullRequest($client->gitHubRepository(), $pullRequest->number, $pullRequest->headSha))->dto();
    }
}
