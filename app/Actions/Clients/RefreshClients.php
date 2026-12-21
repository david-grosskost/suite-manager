<?php

namespace App\Actions\Clients;

use App\Jobs\RefreshClientsInBackground;
use App\Support\Clients\ClientRefresh;

/**
 * Asks for a refresh of every client's snapshot, in the background (the
 * « Actualiser » button): false when one already runs.
 */
final class RefreshClients
{
    public function __construct(private readonly ClientRefresh $refresh) {}

    public function handle(): bool
    {
        if (! $this->refresh->start()) {
            return false;
        }

        RefreshClientsInBackground::dispatch();

        return true;
    }
}
