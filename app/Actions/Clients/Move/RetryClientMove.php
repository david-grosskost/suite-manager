<?php

namespace App\Actions\Clients\Move;

use App\Exceptions\ClientBusy;
use App\Jobs\MoveClient;
use App\Models\ClientMove;

/**
 * « Relancer »: a move stopped with nothing changed for the client starts
 * again from its step. A failed run is launched again; a run that may still
 * go on, or that succeeded, is followed, never launched twice.
 */
final class RetryClientMove
{
    /**
     * False when the move cannot be run again (an administrator takes it up).
     *
     * @throws ClientBusy
     */
    public function handle(ClientMove $move): bool
    {
        if (! $move->canRetry()) {
            return false;
        }

        if (StartClientMove::isBusy($move->repository)) {
            throw new ClientBusy;
        }

        $move->restart();
        MoveClient::dispatch($move);

        return true;
    }
}
