<?php

namespace App\Models;

use App\Enums\ClientMoveState;
use App\Enums\ClientMoveStep;
use App\Enums\ClientRunStatus;
use App\Http\Integrations\GitHub\Data\Repository;
use Database\Factories\ClientMoveFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * The move of a client's production, staging or both to other servers
 * (« Modifier l'emplacement sur les serveurs »), run by MoveClient. The
 * workflow « Déménager » never changes DEPLOY_HOST: this move writes it once
 * the workflow succeeded.
 *
 * @property int $id
 * @property string $repository suitecrm-client-<slug>
 * @property int $user_id
 * @property-read User $launcher
 * @property int|null $production_server_id the production's new server, null when it stays
 * @property-read Server|null $productionServer
 * @property int|null $staging_server_id the staging's new server, null when it stays
 * @property-read Server|null $stagingServer
 * @property string|null $old_production_host DEPLOY_HOST of the production before the move
 * @property string|null $old_staging_host DEPLOY_HOST of the staging before the move
 * @property string|null $production_slug APP_SLUG of the production: its folder on the old server
 * @property ClientMoveStep $step
 * @property ClientMoveState $state
 * @property string|null $failure why the current step stopped
 * @property bool $retryable whether « Relancer » is safe after that failure
 * @property string|null $deploy_public_key « ssh-ed25519 … » made for this move, when none was known
 * @property string|null $pending_deploy_key its private part (encrypted), until the servers accept it
 * @property int|null $run_id the GitHub run the current step follows
 * @property string|null $run_url
 * @property ClientRunStatus|null $run_status
 * @property Carbon|null $production_moved_at when « Déménager » of the production succeeded
 * @property Carbon|null $staging_moved_at when « Déménager » of the staging succeeded
 * @property Carbon|null $cleaned_at when someone said the old production was removed
 * @property Carbon|null $finished_at
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
#[Fillable([
    'repository', 'user_id', 'production_server_id', 'staging_server_id', 'old_production_host', 'old_staging_host',
    'production_slug', 'step', 'state', 'failure', 'retryable', 'deploy_public_key', 'pending_deploy_key', 'run_id', 'run_url', 'run_status',
    'production_moved_at', 'staging_moved_at', 'cleaned_at', 'finished_at',
])]
#[Hidden(['pending_deploy_key'])]
class ClientMove extends Model
{
    /** @use HasFactory<ClientMoveFactory> */
    use HasFactory;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'step' => ClientMoveStep::class,
            'state' => ClientMoveState::class,
            'retryable' => 'boolean',
            'pending_deploy_key' => 'encrypted',
            'run_id' => 'integer',
            'run_status' => ClientRunStatus::class,
            'production_moved_at' => 'datetime',
            'staging_moved_at' => 'datetime',
            'cleaned_at' => 'datetime',
            'finished_at' => 'datetime',
        ];
    }

    /**
     * Who launched it.
     *
     * @return BelongsTo<User, $this>
     */
    public function launcher(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    /**
     * @return BelongsTo<Server, $this>
     */
    public function productionServer(): BelongsTo
    {
        return $this->belongsTo(Server::class, 'production_server_id');
    }

    /**
     * @return BelongsTo<Server, $this>
     */
    public function stagingServer(): BelongsTo
    {
        return $this->belongsTo(Server::class, 'staging_server_id');
    }

    public function gitHubRepository(): Repository
    {
        return Repository::ofPlatform($this->repository);
    }

    public function isRunning(): bool
    {
        return $this->state === ClientMoveState::Running;
    }

    /**
     * Whether its run, if any, is « Autoriser une clé ».
     */
    public function isAtKeyStep(): bool
    {
        return $this->step === ClientMoveStep::Key;
    }

    /**
     * Whether the run of its current step still goes on.
     */
    public function isRunInProgress(): bool
    {
        return $this->run_id !== null && $this->run_status?->isInProgress() === true;
    }

    /**
     * Failed with nothing changed for the client: safe to run again.
     */
    public function canRetry(): bool
    {
        return $this->state === ClientMoveState::Failed && $this->retryable;
    }

    /**
     * « Abandonner »: stopped on a step, whether « Relancer » is safe or not.
     */
    public function canAbandon(): bool
    {
        return $this->state === ClientMoveState::Failed;
    }

    /**
     * The new servers nothing moved to.
     *
     * @return list<Server>
     */
    public function unusedDestinations(): array
    {
        return array_values(array_filter([
            $this->production_moved_at === null ? $this->productionServer : null,
            $this->staging_moved_at === null ? $this->stagingServer : null,
        ]));
    }

    /**
     * What an abandoned move may leave to do by hand, from the step it
     * stopped on.
     *
     * @return list<string> the keys of clients.move.leftovers
     */
    public function leftovers(): array
    {
        if ($this->state !== ClientMoveState::Abandoned) {
            return [];
        }

        $atKey = $this->isAtKeyStep();
        $environment = match ($this->step) {
            ClientMoveStep::Production => 'production',
            ClientMoveStep::Staging => 'staging',
            default => null,
        };
        $moved = $environment !== null && ($environment === 'production' ? $this->production_moved_at : $this->staging_moved_at) !== null;

        return array_values(array_filter([
            // Never read to its end: it may still wait for an approval.
            $this->run_id !== null && ($this->run_status === null || $this->isRunInProgress()) ? 'run' : null,
            // A new pair, perhaps on some servers already (its run did not succeed).
            $atKey && $this->deploy_public_key !== null && $this->run_status !== ClientRunStatus::Success ? 'new_key' : null,
            // The client's key, on servers it does not use.
            $this->unusedDestinations() !== [] && (! $atKey || ($this->run_id !== null && ($this->deploy_public_key === null || $this->run_status === ClientRunStatus::Success))) ? 'servers' : null,
            $moved ? "deploy_host_{$environment}" : null,
            $environment !== null && ! $moved && ! $this->retryable ? $environment : null,
        ]));
    }

    /**
     * The new server of an environment (production or staging), null when it stays.
     */
    public function destination(string $environment): ?Server
    {
        return $environment === 'production' ? $this->productionServer : $this->stagingServer;
    }

    /**
     * The step is done: the next one becomes current, with no run of its own yet.
     */
    public function advance(): void
    {
        $next = $this->step->next();

        $this->update([
            'step' => $next,
            'state' => $next === ClientMoveStep::Done ? ClientMoveState::Done : ClientMoveState::Running,
            'finished_at' => $next === ClientMoveStep::Done ? now() : null,
            'failure' => null, 'retryable' => false,
            'run_id' => null, 'run_url' => null, 'run_status' => null,
        ]);
    }

    public function markFailed(string $reason, bool $retryable): void
    {
        $this->update(['state' => ClientMoveState::Failed, 'failure' => $reason, 'retryable' => $retryable, 'finished_at' => now()]);
    }

    /**
     * Started again from its failed step. A run that failed is launched
     * again; one that may still go on, or that succeeded, is kept and
     * followed: a move is never launched twice.
     */
    public function restart(): void
    {
        $keepRun = $this->run_id !== null && ($this->run_status === null || $this->isRunInProgress() || $this->run_status === ClientRunStatus::Success);

        $this->update([
            'state' => ClientMoveState::Running, 'failure' => null, 'retryable' => false, 'finished_at' => null,
            ...($keepRun ? [] : ['run_id' => null, 'run_url' => null, 'run_status' => null]),
        ]);
    }
}
