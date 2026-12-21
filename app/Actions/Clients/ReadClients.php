<?php

namespace App\Actions\Clients;

use App\Models\ClientSnapshot;
use App\Support\Clients\ClientState;

/**
 * The clients' productions, as last read in GitHub: their snapshots
 * (RefreshClientSnapshots), sorted by repository. The database only: never a
 * request to GitHub.
 */
final class ReadClients
{
    public const string TEMPLATE = 'suitecrm-client-template';

    /**
     * @return list<ClientState>
     */
    public function handle(): array
    {
        return array_values(ClientSnapshot::query()
            ->orderBy('repository')
            ->get()
            ->map(fn (ClientSnapshot $snapshot): ClientState => $snapshot->toState())
            ->all());
    }
}
