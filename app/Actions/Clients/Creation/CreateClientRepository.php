<?php

namespace App\Actions\Clients\Creation;

use App\Actions\Clients\ReadClients;
use App\Http\Integrations\GitHub\Data\Repository;
use App\Http\Integrations\GitHub\GitHubConnector;
use App\Http\Integrations\GitHub\Requests\CreateRepositoryFromTemplate;
use App\Http\Integrations\GitHub\Requests\GetRepository;
use App\Models\Client;
use Saloon\Exceptions\Request\Statuses\NotFoundException;

/**
 * Step repository: suitecrm-client-<slug>, created from the client template
 * with the App's installation token. Already there (a step run again after a
 * failure): nothing to do.
 */
final class CreateClientRepository
{
    public function __construct(private readonly GitHubConnector $github) {}

    public function handle(Client $client): void
    {
        if ($this->exists($client->gitHubRepository())) {
            return;
        }

        $this->github->send(new CreateRepositoryFromTemplate(
            Repository::ofPlatform(ReadClients::TEMPLATE),
            $client->gitHubRepository(),
            __('clients.creation.description', ['name' => $client->name]),
        ));
    }

    public function exists(Repository $repository): bool
    {
        try {
            $this->github->send(new GetRepository($repository));

            return true;
        } catch (NotFoundException) {
            return false;
        }
    }
}
