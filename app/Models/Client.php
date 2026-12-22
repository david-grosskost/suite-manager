<?php

namespace App\Models;

use App\Enums\ClientRunStatus;
use App\Enums\ClientStep;
use App\Enums\ClientStepStatus;
use App\Http\Integrations\GitHub\Data\Repository;
use App\Support\Clients\ClientState;
use Database\Factories\ClientFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A client on its way from a ready demo to its production: what the
 * suite-manager has done, step by step. Once in production, the clients list
 * reads the client from GitHub; this record keeps where it came from.
 *
 * @property int $id
 * @property string $name Atelier Martin
 * @property string $slug atelier-martin
 * @property string $repository suitecrm-client-atelier-martin
 * @property int|null $demo_id
 * @property-read Demo|null $demo
 * @property int $production_server_id
 * @property-read Server $productionServer
 * @property int $staging_server_id
 * @property-read Server $stagingServer
 * @property ClientStep $step the current step, Done at the end
 * @property array<string, array{status: string, started_at: string|null, completed_at: string|null}>|null $steps by ClientStep value
 * @property string|null $failure why the current step failed
 * @property string|null $deploy_public_key « ssh-ed25519 … » of its deploy key (the private one is only in GitHub)
 * @property string|null $pending_deploy_key the private one (encrypted), only until the servers accept the public one
 * @property Carbon|null $key_authorized_at when the servers accepted it
 * @property int|null $run_id the workflow run of the current step
 * @property string|null $run_url
 * @property ClientRunStatus|null $run_status
 * @property string|null $pull_request_url the pull request the current step merges
 * @property string|null $release_sha the commit of main that merged its first release pull request
 * @property int|null $promote_stage 1 while Passer en prod deploys the production, 2 while it takes the demo over
 * @property bool $retry_blocked a failure « Relancer » must not touch
 * @property Carbon|null $promoted_at
 * @property int $user_id
 * @property-read User $launcher
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
#[Fillable([
    'name', 'slug', 'repository', 'demo_id', 'production_server_id', 'staging_server_id', 'step', 'steps', 'failure', 'user_id',
    'deploy_public_key', 'pending_deploy_key', 'key_authorized_at', 'run_id', 'run_url', 'run_status', 'pull_request_url',
    'release_sha', 'promote_stage', 'retry_blocked', 'promoted_at',
])]
#[Hidden(['pending_deploy_key'])]
class Client extends Model
{
    /** @use HasFactory<ClientFactory> */
    use HasFactory;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'step' => ClientStep::class,
            'steps' => 'array',
            'pending_deploy_key' => 'encrypted',
            'key_authorized_at' => 'datetime',
            'run_id' => 'integer',
            'run_status' => ClientRunStatus::class,
            'promote_stage' => 'integer',
            'retry_blocked' => 'boolean',
            'promoted_at' => 'datetime',
        ];
    }

    public static function repositoryFor(string $slug): string
    {
        return ClientState::REPOSITORY_PREFIX.$slug;
    }

    /**
     * The clients not in production yet.
     *
     * @param  Builder<Client>  $query
     */
    #[Scope]
    protected function inCreation(Builder $query): void
    {
        $query->where('step', '!=', ClientStep::Done->value);
    }

    /**
     * The demo it comes from.
     *
     * @return BelongsTo<Demo, $this>
     */
    public function demo(): BelongsTo
    {
        return $this->belongsTo(Demo::class);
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

    /**
     * Who launched it.
     *
     * @return BelongsTo<User, $this>
     */
    public function launcher(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function gitHubRepository(): Repository
    {
        return Repository::ofPlatform($this->repository);
    }

    public function isInCreation(): bool
    {
        return $this->step !== ClientStep::Done;
    }

    /**
     * Whether its run, if any, is « Autoriser une clé ».
     */
    public function isAtKeyStep(): bool
    {
        return $this->step === ClientStep::Key;
    }

    /**
     * Whether the run of its current step still goes on.
     */
    public function isRunInProgress(): bool
    {
        return $this->run_id !== null && $this->run_status?->isInProgress() === true;
    }

    public function stepStatus(ClientStep $step): ClientStepStatus
    {
        $status = $this->steps[$step->value]['status'] ?? null;

        return ClientStepStatus::tryFrom((string) $status) ?? ClientStepStatus::Pending;
    }

    /**
     * Whether its current step failed and waits to be run again.
     */
    public function hasFailed(): bool
    {
        return $this->isInCreation() && $this->stepStatus($this->step) === ClientStepStatus::Failed;
    }

    /**
     * Failed, and safe to run again: not a Passer en prod stopped after the
     * demo's restore began (left to an administrator).
     */
    public function canRetry(): bool
    {
        return $this->hasFailed() && ! $this->retry_blocked;
    }

    public function markRunning(ClientStep $step): void
    {
        // Read again while it waits on GitHub: it keeps the time it started.
        if ($this->stepStatus($step) !== ClientStepStatus::Running) {
            $this->setStep($step, ClientStepStatus::Running, startedAt: now()->toIso8601String());
        }

        $this->update(['step' => $step, 'failure' => null]);
    }

    /**
     * The step is done: the next one becomes current.
     */
    public function markDone(ClientStep $step): void
    {
        $this->setStep($step, ClientStepStatus::Done, completedAt: now()->toIso8601String());
        // The next step starts with no run or pull request of its own yet.
        $this->update([
            'step' => $step->next(), 'failure' => null,
            'run_id' => null, 'run_url' => null, 'run_status' => null, 'pull_request_url' => null,
        ]);
    }

    public function markFailed(ClientStep $step, string $reason): void
    {
        $this->setStep($step, ClientStepStatus::Failed, completedAt: now()->toIso8601String());
        $this->update(['step' => $step, 'failure' => $reason]);
    }

    private function setStep(ClientStep $step, ClientStepStatus $status, ?string $startedAt = null, ?string $completedAt = null): void
    {
        $steps = $this->steps ?? [];
        $previous = $steps[$step->value] ?? ['started_at' => null, 'completed_at' => null];

        $steps[$step->value] = [
            'status' => $status->value,
            'started_at' => $startedAt ?? $previous['started_at'],
            'completed_at' => $completedAt,
        ];

        $this->steps = $steps;
    }
}
