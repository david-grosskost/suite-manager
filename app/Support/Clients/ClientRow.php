<?php

namespace App\Support\Clients;

use App\Models\Client;
use App\Models\Server;

/**
 * A line of the clients list: the client's production, and the recorded
 * server its DEPLOY_HOST names (null when no recorded server has that address),
 * the one of its staging, and, while the suite-manager creates it, where its
 * creation stands.
 */
final readonly class ClientRow
{
    public function __construct(
        public ClientState $client,
        public ?Server $server,
        public ?Client $creation = null,
        /** The name of the client the suite-manager created (clients), creation over or not. */
        public ?string $recordedName = null,
        /** The recorded server its staging's DEPLOY_HOST names. */
        public ?Server $stagingServer = null,
        /** Its latest scans, read for the page of the list shown only. */
        public ?ClientSecurity $security = null,
    ) {}

    public function withSecurity(ClientSecurity $security): self
    {
        return new self($this->client, $this->server, $this->creation, $this->recordedName, $this->stagingServer, $security);
    }

    /**
     * Its name: the one recorded by the suite-manager, else its README's
     * title, else its slug.
     */
    public function name(): string
    {
        return $this->creation->name ?? $this->recordedName ?? $this->client->name ?? $this->client->slug();
    }
}
