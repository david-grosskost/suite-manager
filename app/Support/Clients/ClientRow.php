<?php

namespace App\Support\Clients;

use App\Models\Client;
use App\Models\Server;

/**
 * A line of the clients list: the client's production, and the recorded
 * server its DEPLOY_HOST names (null when no recorded server has that address),
 * and, while the suite-manager creates it, where its creation stands.
 */
final readonly class ClientRow
{
    public function __construct(
        public ClientState $client,
        public ?Server $server,
        public ?Client $creation = null,
    ) {}
}
