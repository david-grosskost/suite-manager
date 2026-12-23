<?php

namespace App\Http\Controllers;

use App\Http\Requests\Monitoring\GrafanaCallRequest;
use App\Jobs\ReceiveMonitoringAlerts;
use Illuminate\Http\Response;

/**
 * Grafana's calls when an alert starts, is repeated or is over
 * (routes/webhooks.php: the secret, and a limited rate).
 */
final class GrafanaWebhookController extends Controller
{
    public function __invoke(GrafanaCallRequest $request): Response
    {
        $reports = $request->reports();

        if ($reports !== []) {
            ReceiveMonitoringAlerts::dispatch($reports);
        }

        return response()->noContent(Response::HTTP_ACCEPTED);
    }
}
