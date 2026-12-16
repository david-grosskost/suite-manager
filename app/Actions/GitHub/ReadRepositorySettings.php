<?php

namespace App\Actions\GitHub;

use App\Http\Integrations\GitHub\Data\InstallationRepository;
use App\Http\Integrations\GitHub\GitHubConnector;
use App\Http\Integrations\GitHub\Requests\GetRepositorySecret;
use App\Http\Integrations\GitHub\Requests\GetRepositoryVariable;
use App\Support\GitHub\GitHubFailure;
use App\Support\GitHub\RepositorySettingsState;
use Carbon\CarbonImmutable;
use Illuminate\Container\Attributes\Config;
use Saloon\Exceptions\Request\Statuses\NotFoundException;
use Throwable;

/**
 * Where the GitHub settings of every SuiteCRM repository stand: the Client ID
 * variable (present, up to date) and the key secret (present, when written).
 * Reads only.
 */
final class ReadRepositorySettings
{
    public function __construct(
        private readonly GitHubConnector $github,
        private readonly ListPlatformRepositories $listRepositories,
        #[Config('services.github.app.client_id')] private readonly ?string $clientId,
    ) {}

    /**
     * @return list<RepositorySettingsState>
     */
    public function handle(): array
    {
        return array_map(
            fn (InstallationRepository $repository): RepositorySettingsState => $this->read($repository),
            $this->listRepositories->handle(withSuiteManager: true),
        );
    }

    private function read(InstallationRepository $repository): RepositorySettingsState
    {
        try {
            $variable = $this->variable($repository);
            $secretUpdatedAt = $this->secretUpdatedAt($repository);
        } catch (Throwable $exception) {
            return new RepositorySettingsState($repository, false, false, null, GitHubFailure::reason($exception));
        }

        return new RepositorySettingsState(
            $repository,
            variablePresent: $variable !== null,
            variableUpToDate: $variable !== null && $variable === $this->clientId,
            secretUpdatedAt: $secretUpdatedAt,
        );
    }

    private function variable(InstallationRepository $repository): ?string
    {
        try {
            /** @var string */
            return $this->github->send(new GetRepositoryVariable($repository->repository, SyncRepositorySettings::VARIABLE))->dto();
        } catch (NotFoundException) {
            return null;
        }
    }

    private function secretUpdatedAt(InstallationRepository $repository): ?CarbonImmutable
    {
        try {
            /** @var CarbonImmutable */
            return $this->github->send(new GetRepositorySecret($repository->repository, SyncRepositorySettings::SECRET))->dto();
        } catch (NotFoundException) {
            return null;
        }
    }
}
