<?php

namespace App\Jobs;

use App\Actions\Demos\NotifyDemoExtensionsAdded;
use App\Actions\Demos\NotifyDemoFinished;
use App\Actions\Demos\NotifyDemoUpdated;
use App\Actions\Demos\RefreshDemoProgress;
use App\Enums\DemoFailure;
use App\Enums\DemoStatus;
use App\Models\Demo;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

/**
 * Follows the GitHub run at work on a demo until its end: reads it,
 * then goes back to the queue, so that several demos are followed at the same time.
 */
final class FollowDemo implements ShouldQueue
{
    use Queueable;

    /**
     * Seconds between two readings.
     */
    public const int INTERVAL = 5;

    /**
     * GitHub may fail to answer now and then.
     */
    public int $maxExceptions = 10;

    public int $backoff = 15;

    public bool $deleteWhenMissingModels = true;

    public function __construct(
        public readonly Demo $demo,
        public readonly int $runId,
    ) {}

    /**
     * A creation takes a few minutes; beyond this, something is stuck.
     */
    public function retryUntil(): CarbonImmutable
    {
        return CarbonImmutable::now()->addMinutes(45);
    }

    public function handle(RefreshDemoProgress $refreshProgress): void
    {
        if (! $this->isCurrent()) {
            return;
        }

        $refreshProgress->handle($this->demo, $this->runId);

        if ($this->isCurrent()) {
            $this->release(self::INTERVAL);
        }
    }

    /**
     * The run could not be followed to its end.
     */
    public function failed(?Throwable $exception): void
    {
        if ($this->isCurrent()) {
            $wasCreating = $this->demo->status === DemoStatus::Creating;
            $wasUpdating = $this->demo->status === DemoStatus::Updating;
            $wasAddingExtensions = $this->demo->status === DemoStatus::AddingExtensions;

            $this->demo->update(match ($this->demo->status) {
                DemoStatus::Deleting => ['status' => DemoStatus::Failed, 'failure' => DemoFailure::Deletion],
                DemoStatus::Configuring => ['status' => DemoStatus::Ready, 'failure' => DemoFailure::Configuration],
                // Not known to be installed: kept to launch again.
                DemoStatus::AddingExtensions => ['status' => DemoStatus::Ready, 'failure' => DemoFailure::Extensions],
                DemoStatus::Updating => ['status' => DemoStatus::Ready, 'failure' => DemoFailure::Update],
                default => ['status' => DemoStatus::Failed, 'failure' => DemoFailure::Lost],
            });

            if ($wasCreating) {
                app(NotifyDemoFinished::class)->handle($this->demo);
            }

            if ($wasAddingExtensions) {
                app(NotifyDemoExtensionsAdded::class)->handle($this->demo, false);
            }

            if ($wasUpdating) {
                app(NotifyDemoUpdated::class)->handle($this->demo, false);
            }
        }
    }

    /**
     * Whether this run is still at work on the demo (not over, no other run since).
     *
     * @phpstan-impure reading the run changes the demo
     */
    private function isCurrent(): bool
    {
        return $this->demo->exists && $this->demo->run_id === $this->runId && $this->demo->isInProgress();
    }
}
