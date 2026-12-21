<?php

namespace App\Actions\Clients\Move;

use App\Models\ClientMove;

/**
 * Someone removed the old production from its old server by hand (server.sh
 * retire, standby@forget): the client's page stops reminding it.
 */
final class MarkMoveCleaned
{
    public function handle(ClientMove $move): void
    {
        if ($move->production_moved_at !== null && $move->cleaned_at === null) {
            $move->update(['cleaned_at' => now()]);
        }
    }
}
