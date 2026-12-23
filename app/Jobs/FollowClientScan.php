<?php

namespace App\Jobs;

use App\Actions\Clients\Scan\RefreshClientScan;
use App\Enums\ClientScanStatus;
use App\Models\ClientScan;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

/**
 * Follows a client's scan until its run is over and its report read, going
 * back to the queue between two readings.
 */
final class FollowClientScan implements ShouldQueue
{
    use Queueable;

    /**
     * Seconds between two readings: a scan lasts a few minutes.
     */
    public const int INTERVAL = 15;

    /**
     * GitHub may fail to answer now and then.
     */
    public int $maxExceptions = 10;

    public int $backoff = 30;

    public bool $deleteWhenMissingModels = true;

    public function __construct(public readonly ClientScan $scan) {}

    /**
     * A few minutes of work, and the time to wait for a machine of GitHub.
     */
    public function retryUntil(): CarbonImmutable
    {
        return CarbonImmutable::now()->addHour();
    }

    public function handle(RefreshClientScan $refreshScan): void
    {
        $refreshScan->handle($this->scan);

        if ($this->scan->isRunning()) {
            $this->release(self::INTERVAL);
        }
    }

    /**
     * Not followed to its end: another scan may be launched.
     */
    public function failed(?Throwable $exception): void
    {
        $this->scan->finish(ClientScanStatus::Lost);
    }
}
