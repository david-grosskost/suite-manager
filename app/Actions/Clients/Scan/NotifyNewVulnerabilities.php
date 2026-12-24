<?php

namespace App\Actions\Clients\Scan;

use App\Enums\ClientScanStatus;
use App\Enums\PermissionName;
use App\Models\ClientScan;
use App\Models\User;
use App\Notifications\ClientVulnerable;
use Illuminate\Support\Facades\Notification;

/**
 * Tells the people who receive the alerts, on their subscribed browsers, that a client's
 * image has a critical vulnerability: when it had none at its last valid
 * scan, or when one was not there. The same ones, week after week, are
 * announced once.
 */
final class NotifyNewVulnerabilities
{
    public function handle(ClientScan $scan): void
    {
        if ($scan->status !== ClientScanStatus::Critical) {
            return;
        }

        $previous = ClientScan::query()->where('repository', $scan->repository)->where('id', '<', $scan->id)->valid()->latest('id')->first();

        if (array_diff($scan->criticalIds(), $previous?->criticalIds() ?? []) === []) {
            return;
        }

        Notification::send(
            User::query()->toAlert(PermissionName::ViewClients)->get(),
            new ClientVulnerable($scan),
        );
    }
}
