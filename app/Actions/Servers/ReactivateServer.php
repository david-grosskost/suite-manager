<?php

namespace App\Actions\Servers;

use App\Models\Server;

/**
 * Puts a retired server back in service.
 */
final class ReactivateServer
{
    /**
     * Reactivate the server.
     */
    public function handle(Server $server): void
    {
        $server->forceFill(['retired_at' => null])->save();
    }
}
