<?php

namespace App\Actions\Clients;

use App\Enums\ClientAction;
use App\Models\ClientRun;
use App\Models\User;
use App\Support\Clients\ClientState;

/**
 * Deploys a released version (its tag) of a client to production or staging:
 * deploy.yml from that tag. In production, GitHub waits for the approval of
 * the environment.
 */
final class DeployClientVersion
{
    public function __construct(private readonly StartClientRun $startRun) {}

    public function handle(ClientState $client, string $tag, string $environment, User $user): ClientRun
    {
        return $this->startRun->handle($client, ClientAction::Deploy, $environment, $tag, ['environment' => $environment], $user);
    }
}
