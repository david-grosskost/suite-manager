<?php

namespace App\Jobs;

use App\Actions\Demos\RefreshDemoProgress;
use App\Enums\DemoFailure;
use App\Enums\DemoStatus;
use App\Models\Demo;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

/**
 * Follows the GitHub run creating a demo until its end: reads it, then goes
 * back to the queue, so that several demos are followed at the same time.
 */
final class FollowDemoCreation implements ShouldQueue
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
     * A creation takes one to two minutes; beyond this, something is stuck.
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

        if ($this->demo->status === DemoStatus::Creating) {
            $this->release(self::INTERVAL);
        }
    }

    /**
     * The run could not be followed to its end.
     */
    public function failed(?Throwable $exception): void
    {
        if ($this->isCurrent()) {
            $this->demo->update(['status' => DemoStatus::Failed, 'failure' => DemoFailure::Lost]);
        }
    }

    /**
     * Whether the demo is still being created by this run (not launched again since).
     */
    private function isCurrent(): bool
    {
        return $this->demo->run_id === $this->runId && $this->demo->status === DemoStatus::Creating;
    }
}
