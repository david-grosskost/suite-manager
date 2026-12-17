<?php

namespace App\Actions\Clients;

use App\Enums\ClientAction;
use App\Models\ClientRun;
use App\Models\User;
use App\Support\Clients\ClientState;

/**
 * Prepares a client's staging: staging.yml from main, with a copy of the
 * production (GitHub then waits for the approval of production) or not, and
 * extensions to try there.
 */
final class PrepareClientStaging
{
    public function __construct(private readonly StartClientRun $startRun) {}

    /**
     * @param  list<string>  $extensions
     */
    public function handle(ClientState $client, bool $refresh, array $extensions, User $user): ClientRun
    {
        return $this->startRun->handle($client, ClientAction::Staging, 'staging', 'main', [
            'refresh' => $refresh,
            'extensions' => implode(' ', $extensions),
        ], $user);
    }
}
