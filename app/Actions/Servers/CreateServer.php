<?php

namespace App\Actions\Servers;

use App\Models\Server;

/**
 * Records a server that is already installed (guide "VPS pour les nuls"):
 * nothing is done on the server itself.
 */
final class CreateServer
{
    /**
     * @param  array{name: string, host: string, hosting_provider_id: int, ssh_host_key: string, hosts_demos: bool, hosts_staging: bool, hosts_production: bool, standby_server_id: int|null, comment: string|null}  $details
     */
    public function handle(array $details): Server
    {
        return Server::query()->create($details);
    }
}
