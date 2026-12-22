<?php

namespace App\Actions\Clients;

use App\Actions\Clients\Creation\AuthorizeClientKey;
use App\Enums\ClientMoveStep;
use App\Enums\ClientRunStatus;
use App\Enums\PendingKeyOutcome;
use App\Exceptions\PendingKeyKept;
use App\Http\Integrations\GitHub\Data\Repository;
use App\Http\Integrations\GitHub\Data\WorkflowRun;
use App\Http\Integrations\GitHub\GitHubConnector;
use App\Http\Integrations\GitHub\Requests\GetWorkflowRun;
use App\Models\Client;
use App\Models\ClientMove;
use App\Support\GitHub\GitHubFailure;
use App\Support\GitHub\RepositorySettingsWriter;
use Throwable;

/**
 * Before a pending deploy key is erased: when « Autoriser une clé » succeeded,
 * the servers accept only that key, so it is first sealed into
 * DEPLOY_SSH_KEY. The run is read again in GitHub: the status recorded here
 * may be old. The row is not saved (its run_status is only set on the model):
 * the caller erases the key, and only if nothing was thrown.
 */
final class SettlePendingKey
{
    public function __construct(
        private readonly GitHubConnector $github,
        private readonly RepositorySettingsWriter $writer,
    ) {}

    /**
     * @throws PendingKeyKept when the key must stay
     */
    public function handle(Client|ClientMove $row): PendingKeyOutcome
    {
        if ($row->getRawOriginal('pending_deploy_key') === null) {
            return PendingKeyOutcome::None;
        }

        // Never sent to « Autoriser une clé », or the run is another step's.
        if ($row->run_id === null || ! $row->isAtKeyStep()) {
            return PendingKeyOutcome::NotAuthorized;
        }

        try {
            /** @var WorkflowRun $run */
            $run = $this->github->send(new GetWorkflowRun(Repository::ofPlatform(AuthorizeClientKey::CORE), $row->run_id))->dto();
        } catch (Throwable $exception) {
            throw new PendingKeyKept(__('clients.pending_keys.unreadable', ['reason' => GitHubFailure::reason($exception)]), previous: $exception);
        }

        $status = ClientRunStatus::of($run);

        if ($status->isInProgress()) {
            throw new PendingKeyKept(__('clients.pending_keys.in_progress'));
        }

        $row->run_status = $status;

        if ($status !== ClientRunStatus::Success) {
            return PendingKeyOutcome::NotAuthorized;
        }

        if ($row instanceof ClientMove && $this->isSuperseded($row)) {
            return PendingKeyOutcome::Superseded;
        }

        try {
            $this->writer->secret($row->gitHubRepository(), AuthorizeClientKey::SECRET, (string) $row->pending_deploy_key);
        } catch (Throwable $exception) {
            throw new PendingKeyKept(__('clients.pending_keys.not_written', ['reason' => GitHubFailure::reason($exception)]), previous: $exception);
        }

        return PendingKeyOutcome::Written;
    }

    /**
     * Whether a later move of the client had its own new key accepted: it
     * replaced this one on the servers.
     */
    private function isSuperseded(ClientMove $move): bool
    {
        return ClientMove::query()
            ->where('repository', $move->repository)
            ->where('id', '>', $move->id)
            ->whereNotNull('deploy_public_key')
            ->where(fn ($query) => $query
                ->where('step', '!=', ClientMoveStep::Key)
                ->orWhere('run_status', ClientRunStatus::Success))
            ->exists();
    }
}
