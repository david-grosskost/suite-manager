<?php

namespace App\Actions\Clients;

use App\Enums\ClientAction;
use App\Models\ClientRun;
use App\Models\User;
use App\Support\Clients\ClientState;

/**
 * Installs extensions on a client's production or staging: extensions.yml
 * from main.
 */
final class InstallClientExtensions
{
    public function __construct(private readonly StartClientRun $startRun) {}

    /**
     * @param  list<string>  $extensions
     */
    public function handle(ClientState $client, string $environment, array $extensions, User $user): ClientRun
    {
        return $this->startRun->handle($client, ClientAction::Extensions, $environment, 'main', [
            'environment' => $environment,
            'extensions' => implode(' ', $extensions),
        ], $user);
    }
}
