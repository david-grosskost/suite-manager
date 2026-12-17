<?php

namespace App\Actions\Clients;

use App\Support\Clients\ClientState;

/**
 * One client, by its slug, among those ReadClients finds (cached): null when
 * no suitecrm-client-<slug> repository is reachable.
 */
final class FindClient
{
    public function __construct(private readonly ReadClients $readClients) {}

    public function handle(string $slug): ?ClientState
    {
        foreach ($this->readClients->handle() as $client) {
            if ($client->slug() === $slug) {
                return $client;
            }
        }

        return null;
    }
}
