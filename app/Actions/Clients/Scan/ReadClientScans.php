<?php

namespace App\Actions\Clients\Scan;

use App\Models\ClientScan;
use App\Support\Clients\ClientScanHistory;
use App\Support\Clients\ClientState;

/**
 * The scans of one client, for its page: those kept (PruneClientScans).
 */
final class ReadClientScans
{
    public function handle(ClientState $client): ClientScanHistory
    {
        return new ClientScanHistory(
            $client,
            ClientScan::query()->where('repository', $client->repository)->with('launcher')->latest('id')->get(),
            StartClientScan::refusal($client),
        );
    }
}
