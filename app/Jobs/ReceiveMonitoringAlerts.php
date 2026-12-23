<?php

namespace App\Jobs;

use App\Actions\Monitoring\ReceiveAlerts;
use App\Support\Monitoring\AlertReport;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Handles a call of Grafana in the background: the call itself is answered
 * at once.
 */
final class ReceiveMonitoringAlerts implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $backoff = 10;

    /**
     * @param  list<AlertReport>  $reports
     */
    public function __construct(public readonly array $reports) {}

    public function handle(ReceiveAlerts $receiveAlerts): void
    {
        $receiveAlerts->handle($this->reports);
    }
}
