<?php

namespace App\Actions\Servers;

use App\Models\Server;
use App\Support\Servers\ServerInstallations;

/**
 * Deletes a server from the suite-manager, only when nothing is installed on
 * it (ReadServerInstallations): no demo, no client's staging or production,
 * and the clients read in GitHub. The machine itself is not touched.
 */
final class DeleteServer
{
    public function __construct(private readonly ReadServerInstallations $readInstallations) {}

    /**
     * The installations that kept it, or null once deleted.
     */
    public function handle(Server $server): ?ServerInstallations
    {
        $installations = $this->readInstallations->handle(collect([$server]))[$server->id];

        if (! $installations->isEmpty()) {
            return $installations;
        }

        $server->delete();

        return null;
    }
}
