<?php

namespace App\Models;

use App\Enums\ClientStep;
use App\Enums\ClientStepStatus;
use App\Http\Integrations\GitHub\Data\Repository;
use App\Support\Clients\ClientState;
use Database\Factories\ClientFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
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
 * @property int $user_id
 * @property-read User $launcher
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
#[Fillable(['name', 'slug', 'repository', 'demo_id', 'production_server_id', 'staging_server_id', 'step', 'steps', 'failure', 'user_id'])]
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

    public function markRunning(ClientStep $step): void
    {
        $this->setStep($step, ClientStepStatus::Running, startedAt: now()->toIso8601String());
        $this->update(['step' => $step, 'failure' => null]);
    }

    /**
     * The step is done: the next one becomes current.
     */
    public function markDone(ClientStep $step): void
    {
        $this->setStep($step, ClientStepStatus::Done, completedAt: now()->toIso8601String());
        $this->update(['step' => $step->next(), 'failure' => null]);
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
