<?php

namespace App\Actions\Clients\Standby;

use App\Http\Integrations\GitHub\Data\Repository;
use App\Http\Integrations\GitHub\GitHubConnector;
use App\Http\Integrations\GitHub\Requests\ListEnvironmentVariables;
use App\Support\Clients\ClientStandbySettings;
use App\Support\Clients\ClientState;
use Carbon\CarbonImmutable;
use Saloon\Exceptions\Request\Statuses\NotFoundException;

/**
 * The standby copy chosen for a client's production, as set in GitHub, and
 * when: what tells whether it was deployed since.
 */
final class ReadClientStandby
{
    public function __construct(private readonly GitHubConnector $github) {}

    public function handle(ClientState $client): ClientStandbySettings
    {
        try {
            /** @var array<string, array{value: string, updated_at: CarbonImmutable|null}> $variables */
            $variables = $this->github->send(new ListEnvironmentVariables(Repository::ofPlatform($client->repository), ClientStandbySettings::ENVIRONMENT))->dto();
        } catch (NotFoundException) {
            return new ClientStandbySettings(environmentExists: false);
        }

        $variable = $variables[ClientStandbySettings::VARIABLE] ?? null;

        return $variable === null || $variable['value'] === ''
            ? new ClientStandbySettings
            : new ClientStandbySettings($variable['value'], $variable['updated_at']);
    }
}
