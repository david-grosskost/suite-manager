<?php

namespace App\Models;

use App\Enums\ClientAction;
use App\Enums\ClientRunStatus;
use App\Http\Integrations\GitHub\Data\Repository;
use Database\Factories\ClientRunFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A workflow launched on a client's repository from the suite-manager.
 *
 * @property int $id
 * @property string $repository suitecrm-client-<slug>
 * @property ClientAction $action
 * @property string $environment production or staging
 * @property string $ref the tag or branch the workflow runs from
 * @property array<string, string|bool> $inputs
 * @property int $user_id
 * @property-read User $launcher
 * @property int|null $run_id
 * @property string|null $run_url
 * @property ClientRunStatus $status
 * @property Carbon|null $finished_at
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
#[Fillable(['repository', 'action', 'environment', 'ref', 'inputs', 'user_id', 'run_id', 'run_url', 'status', 'finished_at'])]
class ClientRun extends Model
{
    /** @use HasFactory<ClientRunFactory> */
    use HasFactory;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'action' => ClientAction::class,
            'inputs' => 'array',
            'run_id' => 'integer',
            'status' => ClientRunStatus::class,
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
     * The runs GitHub has not finished yet.
     *
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function inProgress(Builder $query): void
    {
        $query->whereIn('status', ClientRunStatus::inProgress());
    }

    public function gitHubRepository(): Repository
    {
        return Repository::ofPlatform($this->repository);
    }

    public function isInProgress(): bool
    {
        return $this->status->isInProgress();
    }
}
