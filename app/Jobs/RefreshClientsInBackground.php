<?php

namespace App\Jobs;

use App\Actions\Clients\RefreshClientSnapshots;
use App\Support\Clients\ClientRefresh;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Refreshes the clients' snapshots in the background: all of them (the
 * « Actualiser » button, which raised the flag ClientRefresh), or one client
 * at the end of an action on it.
 */
final class RefreshClientsInBackground implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 600;

    /**
     * @param  string|null  $repository  one client's repository, else all of them
     */
    public function __construct(public readonly ?string $repository = null) {}

    public function handle(RefreshClientSnapshots $refreshSnapshots, ClientRefresh $refresh): void
    {
        try {
            $refreshSnapshots->handle($this->repository);
        } finally {
            if ($this->repository === null) {
                $refresh->release();
            }
        }
    }
}
