<?php

namespace App\Jobs;

use App\Actions\Clients\RefreshClientRun;
use App\Enums\ClientRunStatus;
use App\Models\ClientRun;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

/**
 * Follows a run launched on a client's repository until its end: reads it,
 * then goes back to the queue. While GitHub waits for an approval, it reads
 * less often: a person may take hours to approve.
 */
final class FollowClientRun implements ShouldQueue
{
    use Queueable;

    /**
     * Seconds between two readings while the run works.
     */
    public const int INTERVAL = 10;

    /**
     * Seconds between two readings while GitHub waits for an approval.
     */
    public const int WAITING_INTERVAL = 60;

    /**
     * GitHub may fail to answer now and then.
     */
    public int $maxExceptions = 10;

    public int $backoff = 30;

    public bool $deleteWhenMissingModels = true;

    public function __construct(
        public readonly ClientRun $clientRun,
        public readonly int $runId,
    ) {}

    /**
     * An approval may wait a working day; beyond, the run is left to GitHub.
     */
    public function retryUntil(): CarbonImmutable
    {
        return CarbonImmutable::now()->addHours(24);
    }

    public function handle(RefreshClientRun $refreshRun): void
    {
        if (! $this->isCurrent()) {
            return;
        }

        $refreshRun->handle($this->clientRun);

        if ($this->isCurrent()) {
            $this->release($this->clientRun->status === ClientRunStatus::Waiting ? self::WAITING_INTERVAL : self::INTERVAL);
        }
    }

    /**
     * The run could not be followed to its end: it no longer blocks the client.
     */
    public function failed(?Throwable $exception): void
    {
        if ($this->isCurrent()) {
            $this->clientRun->update(['status' => ClientRunStatus::Lost, 'finished_at' => now()]);
        }
    }

    /**
     * @phpstan-impure reading the run changes it
     */
    private function isCurrent(): bool
    {
        return $this->clientRun->exists && $this->clientRun->run_id === $this->runId && $this->clientRun->isInProgress();
    }
}
