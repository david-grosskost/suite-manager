<?php

namespace App\Actions\Clients\Mail;

use App\Http\Integrations\GitHub\Data\Repository;
use App\Http\Integrations\GitHub\GitHubConnector;
use App\Http\Integrations\GitHub\Requests\GetEnvironmentSecret;
use App\Http\Integrations\GitHub\Requests\GetEnvironmentVariable;
use App\Support\Clients\ClientMailSettings;
use App\Support\Clients\ClientState;
use Carbon\CarbonImmutable;
use Saloon\Exceptions\Request\Statuses\NotFoundException;

/**
 * The e-mail server of a client's production, as set in GitHub (environment
 * production): its variables SMTP_*, and when SMTP_PASSWORD was written.
 */
final class ReadClientMail
{
    public function __construct(private readonly GitHubConnector $github) {}

    public function handle(ClientState $client): ClientMailSettings
    {
        $repository = Repository::ofPlatform($client->repository);
        $port = $this->variable($repository, 'SMTP_PORT');

        return new ClientMailSettings(
            host: $this->variable($repository, 'SMTP_HOST'),
            port: $port !== null && ctype_digit($port) ? (int) $port : 587,
            security: $this->variable($repository, 'SMTP_SECURITY') ?? 'tls',
            user: $this->variable($repository, 'SMTP_USER'),
            fromAddress: $this->variable($repository, 'SMTP_FROM_ADDRESS'),
            fromName: $this->variable($repository, 'SMTP_FROM_NAME'),
            passwordSetAt: $this->passwordSetAt($repository),
        );
    }

    private function variable(Repository $repository, string $name): ?string
    {
        try {
            /** @var string $value */
            $value = $this->github->send(new GetEnvironmentVariable($repository, ClientMailSettings::ENVIRONMENT, $name))->dto();

            return $value === '' ? null : $value;
        } catch (NotFoundException) {
            return null;
        }
    }

    private function passwordSetAt(Repository $repository): ?CarbonImmutable
    {
        try {
            /** @var CarbonImmutable */
            return $this->github->send(new GetEnvironmentSecret($repository, ClientMailSettings::ENVIRONMENT, 'SMTP_PASSWORD'))->dto();
        } catch (NotFoundException) {
            return null;
        }
    }
}
