<?php

namespace App\Actions\Clients\Move;

use App\Models\ClientMove;
use App\Support\GitHub\RepositorySettingsWriter;

/**
 * The step « known_hosts » of a move: the host keys of the new servers added
 * to DEPLOY_KNOWN_HOSTS, the other lines kept (the old servers stay reachable:
 * the old production is removed from there later).
 */
final class AddMoveKnownHosts
{
    public function __construct(
        private readonly RepositorySettingsWriter $writer,
        private readonly ReadKnownHosts $readKnownHosts,
    ) {}

    public function handle(ClientMove $move): void
    {
        $knownHosts = $this->readKnownHosts->handle($move);
        $missing = $this->readKnownHosts->missing($move, $knownHosts);

        if ($missing !== []) {
            $this->writer->variable($move->gitHubRepository(), ReadKnownHosts::VARIABLE, $knownHosts->with($missing)->toString());
        }
    }
}
