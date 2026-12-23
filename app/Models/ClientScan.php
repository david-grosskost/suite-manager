<?php

namespace App\Models;

use App\Enums\ClientScanFailure;
use App\Enums\ClientScanStatus;
use App\Http\Integrations\GitHub\Data\Repository;
use App\Support\Clients\ClientState;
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
 * @property ClientScanFailure|null $failure why a failed scan has no result
 * @property int|null $critical_count the critical vulnerabilities of a valid result
 * @property array{scanned_at: string, os: array{critical: int, high: int}, libraries: array{critical: int, high: int}, critical: list<array{id: string, package: string, installed: string, fixed: string, title: string}>}|null $report of a valid result (ScanReport)
 * @property Carbon|null $finished_at
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
#[Fillable(['repository', 'version', 'user_id', 'run_id', 'run_url', 'status', 'failure', 'critical_count', 'report', 'finished_at'])]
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
            'failure' => ClientScanFailure::class,
            'critical_count' => 'integer',
            'report' => 'array',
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

    /**
     * Those whose verdict says something about the image.
     *
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function valid(Builder $query): void
    {
        $query->whereIn('status', ClientScanStatus::valid());
    }

    /**
     * The identifiers of the critical vulnerabilities found (CVE-…).
     *
     * @return list<string>
     */
    public function criticalIds(): array
    {
        return array_values(array_unique(array_column($this->report['critical'] ?? [], 'id')));
    }

    /**
     * The client, as last read in GitHub.
     */
    public function clientState(): ClientState
    {
        return ClientSnapshot::query()->where('repository', $this->repository)->first()?->toState()
            ?? new ClientState($this->repository, "https://github.com/{$this->gitHubRepository()->owner}/{$this->repository}");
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
