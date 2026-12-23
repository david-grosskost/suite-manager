<?php

namespace App\Models;

use App\Enums\ClientAction;
use App\Enums\ClientRetirementState;
use App\Enums\ClientRetirementStep;
use App\Enums\ClientRunStatus;
use App\Http\Integrations\GitHub\Data\Repository;
use Database\Factories\ClientRetirementFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * « Retirer le client », run by RetireClient: the client removed from the
 * servers, its key, image and repository, then its rows here. Kept once done,
 * as the trace of the client's end (who, when, what was left by hand).
 *
 * @property int $id
 * @property string $repository suitecrm-client-<slug>
 * @property string $slug
 * @property string $name the client's name when it was retired
 * @property int $user_id
 * @property-read User $launcher
 * @property bool $forget_backups its backups and standby copies go too
 * @property bool $delete_repository deleted; false: archived
 * @property ClientRetirementStep $step
 * @property ClientRetirementState $state
 * @property string|null $failure why the current step stopped
 * @property bool $retryable whether « Relancer » may take it up
 * @property int|null $run_id the GitHub run the current step follows
 * @property string|null $run_url
 * @property ClientRunStatus|null $run_status
 * @property string|null $servers_outcome done, nothing (never deployed) or manual (no repository left to run it)
 * @property Carbon|null $key_revoked_at
 * @property string|null $image_outcome deleted, nothing (no image) or manual
 * @property string|null $repository_outcome deleted, archived or gone
 * @property Carbon|null $finished_at
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
#[Fillable([
    'repository', 'slug', 'name', 'user_id', 'forget_backups', 'delete_repository', 'step', 'state', 'failure', 'retryable',
    'run_id', 'run_url', 'run_status', 'servers_outcome', 'key_revoked_at', 'image_outcome', 'repository_outcome', 'finished_at',
])]
class ClientRetirement extends Model
{
    public const string SERVERS_DONE = 'done';

    /** Nothing ever deployed: no workflow to run. */
    public const string SERVERS_NOTHING = 'nothing';

    /** The repository was gone: what may be on the servers is left to do by hand. */
    public const string SERVERS_MANUAL = 'manual';

    public const string IMAGE_DELETED = 'deleted';

    /** No image was ever published. */
    public const string IMAGE_NOTHING = 'nothing';

    public const string IMAGE_MANUAL = 'manual';

    public const string REPOSITORY_DELETED = 'deleted';

    public const string REPOSITORY_ARCHIVED = 'archived';

    public const string REPOSITORY_GONE = 'gone';

    /** @use HasFactory<ClientRetirementFactory> */
    use HasFactory;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'forget_backups' => 'boolean',
            'delete_repository' => 'boolean',
            'step' => ClientRetirementStep::class,
            'state' => ClientRetirementState::class,
            'retryable' => 'boolean',
            'run_id' => 'integer',
            'run_status' => ClientRunStatus::class,
            'key_revoked_at' => 'datetime',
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
     * Not over: running, or stopped on a step.
     *
     * @param  Builder<self>  $query
     */
    public function scopeUnfinished(Builder $query): void
    {
        $query->whereNotIn('state', [ClientRetirementState::Done, ClientRetirementState::Abandoned]);
    }

    public function gitHubRepository(): Repository
    {
        return Repository::ofPlatform($this->repository);
    }

    public function isRunning(): bool
    {
        return $this->state === ClientRetirementState::Running;
    }

    public function isDone(): bool
    {
        return $this->state === ClientRetirementState::Done;
    }

    public function canRetry(): bool
    {
        return $this->state === ClientRetirementState::Failed && $this->retryable;
    }

    public function isAbandoned(): bool
    {
        return $this->state === ClientRetirementState::Abandoned;
    }

    /**
     * « Abandonner »: only while « Retirer le client » was never launched for
     * this retirement (a retry forgets the failed run, its ClientRun stays):
     * nothing was removed yet.
     */
    public function canAbandon(): bool
    {
        return $this->state === ClientRetirementState::Failed
            && $this->step === ClientRetirementStep::Servers
            && $this->servers_outcome === null
            && $this->run_id === null
            && ! ClientRun::query()->where('repository', $this->repository)->where('action', ClientAction::Retire)
                ->where('created_at', '>=', $this->created_at)->exists();
    }

    /**
     * Its image on GHCR, to delete by hand when the App could not.
     */
    public function imageSettingsUrl(): string
    {
        $owner = config()->string('services.github.owner');

        return "https://github.com/users/{$owner}/packages/container/{$this->repository}/settings";
    }

    /**
     * What is left to do by hand once it is over.
     *
     * @return list<string> the keys of clients.retire.manual
     */
    public function manualSteps(): array
    {
        return array_values(array_filter([
            $this->servers_outcome === self::SERVERS_MANUAL ? 'servers' : null,
            $this->image_outcome === self::IMAGE_MANUAL ? 'image' : null,
        ]));
    }

    /**
     * The step is done: the next one becomes current, with no run of its own yet.
     */
    public function advance(): void
    {
        $next = $this->step->next();

        $this->update([
            'step' => $next,
            'state' => $next === ClientRetirementStep::Done ? ClientRetirementState::Done : ClientRetirementState::Running,
            'finished_at' => $next === ClientRetirementStep::Done ? now() : null,
            'failure' => null, 'retryable' => false,
            'run_id' => null, 'run_url' => null, 'run_status' => null,
        ]);
    }

    public function markFailed(string $reason, bool $retryable): void
    {
        $this->update(['state' => ClientRetirementState::Failed, 'failure' => $reason, 'retryable' => $retryable, 'finished_at' => now()]);
    }

    /**
     * Started again from its failed step. A run that failed is launched
     * again; one that may still go on, or that succeeded, is followed.
     */
    public function restart(): void
    {
        $keepRun = $this->run_id !== null && ($this->run_status === null || $this->run_status->isInProgress() || $this->run_status === ClientRunStatus::Success);

        $this->update([
            'state' => ClientRetirementState::Running, 'failure' => null, 'retryable' => false, 'finished_at' => null,
            ...($keepRun ? [] : ['run_id' => null, 'run_url' => null, 'run_status' => null]),
        ]);
    }
}
