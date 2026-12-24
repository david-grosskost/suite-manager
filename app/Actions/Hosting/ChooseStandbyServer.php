<?php

namespace App\Actions\Hosting;

use App\Models\Server;

/**
 * Records which server is to take another one's productions over. Nothing
 * changes on the servers: a person links them (StandbySetup).
 */
final class ChooseStandbyServer
{
    public function handle(Server $server, ?Server $standby): void
    {
        $server->standbyServer()->associate($standby)->save();
    }
}
