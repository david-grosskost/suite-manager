<?php

namespace App\Actions\Clients\Move;

use App\Http\Integrations\GitHub\GitHubConnector;
use App\Http\Integrations\GitHub\Requests\GetRepositoryVariable;
use App\Models\ClientMove;
use App\Models\Server;
use App\Support\Clients\KnownHosts;
use Saloon\Exceptions\Request\Statuses\NotFoundException;

/**
 * The client repository's DEPLOY_KNOWN_HOSTS, and the new servers of a move
 * not in it yet.
 */
final class ReadKnownHosts
{
    public const string VARIABLE = 'DEPLOY_KNOWN_HOSTS';

    public function __construct(private readonly GitHubConnector $github) {}

    public function handle(ClientMove $move): KnownHosts
    {
        try {
            /** @var string $value */
            $value = $this->github->send(new GetRepositoryVariable($move->gitHubRepository(), self::VARIABLE))->dto();
        } catch (NotFoundException) {
            $value = '';
        }

        return KnownHosts::parse($value);
    }

    /**
     * The new servers of the move (production, staging) without their line
     * in DEPLOY_KNOWN_HOSTS, each once.
     *
     * @return list<Server>
     */
    public function missing(ClientMove $move, KnownHosts $knownHosts): array
    {
        $servers = [];

        foreach ([$move->productionServer, $move->stagingServer] as $server) {
            if ($server !== null && ! $knownHosts->has($server)) {
                $servers[$server->id] = $server;
            }
        }

        return array_values($servers);
    }
}
