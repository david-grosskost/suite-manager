<?php

namespace App\Models;

use App\Enums\ClientScanStatus;
use App\Http\Integrations\GitHub\Data\Repository;
use Database\Factories\ClientScanFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A scan of a client's production image for known vulnerabilities (scan.yml
 * of its repository). Apart from ClientRun: it only reads an image, so it
 * neither blocks a deployment nor waits for one.
 *
 * @property int $id
 * @property string $repository suitecrm-client-<slug>
 * @property string $version the version in production when it was launched
 * @property int|null $user_id null: launched by the scheduler
 * @property-read User|null $launcher
 * @property int|null $run_id
 * @property string|null $run_url
 * @property ClientScanStatus $status
 * @property Carbon|null $finished_at
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
#[Fillable(['repository', 'version', 'user_id', 'run_id', 'run_url', 'status', 'finished_at'])]
class ClientScan extends Model
{
    /**
     * Hours after which a scan still running is given up: its job follows it
     * for one hour, so nothing follows it any more.
     */
    public const int ABANDONED_AFTER_HOURS = 2;

    /** @use HasFactory<ClientScanFactory> */
    use HasFactory;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'run_id' => 'integer',
            'status' => ClientScanStatus::class,
            'finished_at' => 'datetime',
        ];
    }

    /**
     * Who launched it; null for the scheduler.
     *
     * @return BelongsTo<User, $this>
     */
    public function launcher(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    /**
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function running(Builder $query): void
    {
        $query->where('status', ClientScanStatus::Running);
    }

    public function gitHubRepository(): Repository
    {
        return Repository::ofPlatform($this->repository);
    }

    public function isRunning(): bool
    {
        return $this->status === ClientScanStatus::Running;
    }

    /**
     * Ends the scan, once: false when it was already over (or erased with
     * its client), so nothing is announced twice.
     *
     * @param  array<string, mixed>  $result
     */
    public function finish(ClientScanStatus $status, array $result = []): bool
    {
        $ended = $this->newQuery()->whereKey($this->id)->running()->exists();

        if ($ended) {
            $this->update([...$result, 'status' => $status, 'finished_at' => now()]);
        }

        return $ended;
    }
}
