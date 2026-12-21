<?php

namespace App\Actions\Servers;

use App\Models\Server;

/**
 * Changes a server's details. What already runs on it is not touched: an
 * unchecked box only stops offering the server for new deployments.
 */
final class UpdateServer
{
    /**
     * @param  array{name: string, host: string, hosting_provider_id: int, ssh_host_key: string, hosts_demos: bool, hosts_staging: bool, hosts_production: bool, standby_server_id: int|null, comment: string|null}  $details
     */
    public function handle(Server $server, array $details): void
    {
        $server->update($details);
    }
}
