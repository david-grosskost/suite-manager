<?php

namespace App\Actions\Clients;

use App\Http\Integrations\GitHub\Data\Release;
use App\Http\Integrations\GitHub\Data\Repository;
use App\Http\Integrations\GitHub\GitHubConnector;
use App\Http\Integrations\GitHub\Requests\ListReleases;
use App\Support\Clients\ClientState;

/**
 * A client's latest published releases, newest first: the versions that can
 * be deployed.
 */
final class ListClientReleases
{
    /**
     * Versions offered in the deployment form.
     */
    public const int LIMIT = 30;

    public function __construct(private readonly GitHubConnector $github) {}

    /**
     * @return list<Release>
     */
    public function handle(ClientState $client, int $limit = self::LIMIT): array
    {
        /** @var list<Release> */
        return $this->github->send(new ListReleases(Repository::ofPlatform($client->repository), $limit))->dto();
    }
}
