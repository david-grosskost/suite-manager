<?php

namespace App\Actions\Clients\Retire;

use App\Models\BackupAttempt;
use App\Models\BackupSnapshot;
use App\Models\Client;
use App\Models\ClientMove;
use App\Models\ClientRetirement;
use App\Models\ClientRun;
use App\Models\ClientScan;
use App\Models\ClientSnapshot;
use App\Models\StandbyPlan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * The step « traces » of a retirement: the client's rows in the
 * suite-manager go (its creation, its snapshot, its actions, its moves, its
 * scans, what is known of its backups). The demo it came from stays as it is. The retirement itself stays,
 * as the trace of who retired the client and when, and is written to the log.
 */
final class EraseClientTraces
{
    public function handle(ClientRetirement $retirement): bool
    {
        DB::transaction(function () use ($retirement): void {
            Client::query()->where('repository', $retirement->repository)->delete();
            ClientSnapshot::query()->where('repository', $retirement->repository)->delete();
            ClientRun::query()->where('repository', $retirement->repository)->delete();
            ClientMove::query()->where('repository', $retirement->repository)->delete();
            ClientScan::query()->where('repository', $retirement->repository)->delete();
            BackupSnapshot::query()->where('client', $retirement->slug)->delete();
            BackupAttempt::query()->where('client', $retirement->slug)->delete();
            StandbyPlan::query()->where('client', $retirement->slug)->delete();
        });

        Log::info('Client retired', [
            'client' => $retirement->slug,
            'repository' => $retirement->repository,
            'by' => $retirement->launcher->name,
            'repository_outcome' => $retirement->repository_outcome,
            'servers_outcome' => $retirement->servers_outcome,
            'image_outcome' => $retirement->image_outcome,
            'backups_forgotten' => $retirement->forget_backups,
        ]);

        return true;
    }
}
