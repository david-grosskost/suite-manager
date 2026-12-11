<?php

namespace App\Actions\Servers;

use App\Models\Server;

/**
 * Takes a server out of service without deleting it: it is no longer
 * offered anywhere, and what refers to it keeps its history.
 */
final class RetireServer
{
    /**
     * Retire the server.
     */
    public function handle(Server $server): void
    {
        if (! $server->isActive()) {
            return;
        }

        $server->forceFill(['retired_at' => now()])->save();
    }
}
