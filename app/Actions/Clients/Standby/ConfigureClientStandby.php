<?php

namespace App\Actions\Clients\Standby;

use App\Enums\StandbySetting;
use App\Http\Integrations\GitHub\Data\Repository;
use App\Support\Clients\ClientStandbySettings;
use App\Support\Clients\ClientState;
use App\Support\GitHub\RepositorySettingsWriter;

/**
 * Chooses how often a client's production is copied to its standby server.
 * « Réglage du serveur » is written too, never removed: the date of the
 * variable tells whether a deployment applied it. Deploys nothing.
 */
final class ConfigureClientStandby
{
    public function __construct(private readonly RepositorySettingsWriter $writer) {}

    public function handle(ClientState $client, StandbySetting $setting): void
    {
        $this->writer->environmentVariable(
            Repository::ofPlatform($client->repository),
            ClientStandbySettings::ENVIRONMENT,
            ClientStandbySettings::VARIABLE,
            $setting->value,
        );
    }
}
