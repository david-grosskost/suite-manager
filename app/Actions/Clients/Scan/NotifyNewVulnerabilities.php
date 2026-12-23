<?php

namespace App\Actions\Clients\Scan;

use App\Enums\ClientScanStatus;
use App\Enums\RoleName;
use App\Models\ClientScan;
use App\Models\User;
use App\Notifications\ClientVulnerable;
use Illuminate\Support\Facades\Notification;

/**
 * Tells the administrators, on their subscribed browsers, that a client's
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
            User::query()->whereHasRole(RoleName::Administrator->value)->whereNull('deactivated_at')->whereHas('pushSubscriptions')->get(),
            new ClientVulnerable($scan),
        );
    }
}
