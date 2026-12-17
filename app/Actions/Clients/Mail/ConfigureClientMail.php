<?php

namespace App\Actions\Clients\Mail;

use App\Http\Integrations\GitHub\Data\Repository;
use App\Support\Clients\ClientMailSettings;
use App\Support\Clients\ClientState;
use App\Support\GitHub\RepositorySettingsWriter;

/**
 * Sets the e-mail server of a client's production in GitHub (environment
 * production): the variables SMTP_*, and the secret SMTP_PASSWORD encrypted
 * with the environment's public key. The password is written, then forgotten:
 * never stored nor sent back. An empty optional value removes its variable.
 * Acts at the next deployment of the production (deploy.yml reads them).
 */
final class ConfigureClientMail
{
    public function __construct(private readonly RepositorySettingsWriter $writer) {}

    /**
     * @param  string|null  $password  null: the one already set stays
     */
    public function handle(ClientState $client, ClientMailSettings $settings, #[\SensitiveParameter] ?string $password): void
    {
        $repository = Repository::ofPlatform($client->repository);
        $environment = ClientMailSettings::ENVIRONMENT;

        $variables = [
            'SMTP_HOST' => $settings->host,
            'SMTP_PORT' => (string) $settings->port,
            'SMTP_SECURITY' => $settings->security,
            'SMTP_USER' => $settings->user,
            'SMTP_FROM_ADDRESS' => $settings->fromAddress,
            'SMTP_FROM_NAME' => $settings->fromName,
        ];

        foreach ($variables as $name => $value) {
            if ($value === null || $value === '') {
                $this->writer->deleteEnvironmentVariable($repository, $environment, $name);
            } else {
                $this->writer->environmentVariable($repository, $environment, $name, $value);
            }
        }

        if ($password !== null && $password !== '') {
            $this->writer->environmentSecret($repository, $environment, 'SMTP_PASSWORD', $password);
        }
    }
}
