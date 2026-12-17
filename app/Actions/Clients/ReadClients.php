<?php

namespace App\Actions\Clients;

use App\Actions\GitHub\ListPlatformRepositories;
use App\Http\Integrations\GitHub\Data\Deployment;
use App\Http\Integrations\GitHub\Data\DeploymentStatus;
use App\Http\Integrations\GitHub\Data\InstallationRepository;
use App\Http\Integrations\GitHub\Data\Release;
use App\Http\Integrations\GitHub\Data\Repository;
use App\Http\Integrations\GitHub\GitHubConnector;
use App\Http\Integrations\GitHub\Requests\GetEnvironmentVariable;
use App\Http\Integrations\GitHub\Requests\GetFileContent;
use App\Http\Integrations\GitHub\Requests\GetLatestRelease;
use App\Http\Integrations\GitHub\Requests\ListDeployments;
use App\Http\Integrations\GitHub\Requests\ListDeploymentStatuses;
use App\Support\Clients\ClientState;
use App\Support\Clients\HostResolver;
use App\Support\GitHub\GitHubFailure;
use Illuminate\Contracts\Cache\Repository as Cache;
use Saloon\Exceptions\Request\Statuses\NotFoundException;
use Throwable;

/**
 * The clients' productions, read from GitHub: every suitecrm-client-*
 * repository of the installation but the template, sorted by name. A few
 * requests per client, so the result is kept CACHE_MINUTES (RefreshClients
 * forgets it). A client that cannot be read gets its error; the others are
 * still read.
 */
final class ReadClients
{
    public const string CACHE_KEY = 'clients.states';

    public const int CACHE_MINUTES = 5;

    public const string TEMPLATE = 'suitecrm-client-template';

    public const string ENVIRONMENT = 'production';

    /**
     * Deployments looked at to find the last one that succeeded.
     */
    private const int DEPLOYMENTS_SCANNED = 10;

    public function __construct(
        private readonly GitHubConnector $github,
        private readonly ListPlatformRepositories $listRepositories,
        private readonly Cache $cache,
        private readonly HostResolver $resolver,
    ) {}

    /**
     * @return list<ClientState>
     */
    public function handle(): array
    {
        // Plain arrays in the cache: it keeps no objects (cache.serializable_classes).
        /** @var list<array{repository: string, html_url: string, app_host: string|null, deploy_host: string|null, deploy_addresses: list<string>, deployed_version: string|null, deployed_at: string|null, environment_url: string|null, latest_release: string|null, released_at: string|null, error: string|null}> $states */
        $states = $this->cache->remember(
            self::CACHE_KEY,
            now()->addMinutes(self::CACHE_MINUTES),
            fn (): array => array_map(
                fn (InstallationRepository $repository): array => $this->read($repository)->toArray(),
                $this->clientRepositories(),
            ),
        );

        return array_map(ClientState::fromArray(...), $states);
    }

    /**
     * @return list<InstallationRepository>
     */
    private function clientRepositories(): array
    {
        return array_values(array_filter(
            $this->listRepositories->handle(),
            fn (InstallationRepository $repository): bool => str_starts_with($repository->repository->name, ClientState::REPOSITORY_PREFIX)
                && $repository->repository->name !== self::TEMPLATE,
        ));
    }

    private function read(InstallationRepository $installed): ClientState
    {
        $repository = $installed->repository;

        try {
            $deployment = $this->lastSuccessfulDeployment($repository);
            $release = $this->latestRelease($repository);
            $deployHost = $this->variable($repository, 'DEPLOY_HOST');

            return new ClientState(
                repository: $repository->name,
                htmlUrl: $installed->htmlUrl,
                appHost: $this->variable($repository, 'APP_HOST'),
                deployHost: $deployHost,
                deployAddresses: $deployHost !== null ? $this->resolver->addresses($deployHost) : [],
                deployedVersion: $deployment['deployment']->ref ?? null,
                deployedAt: $deployment['status']->createdAt ?? null,
                environmentUrl: $deployment['status']->environmentUrl ?? null,
                latestRelease: $release?->tag,
                releasedAt: $release?->publishedAt,
                name: $this->name($repository),
            );
        } catch (Throwable $exception) {
            return new ClientState($repository->name, $installed->htmlUrl, error: GitHubFailure::reason($exception));
        }
    }

    /**
     * The newest deployment whose latest state is a success (older ones turn
     * inactive once a newer one succeeds), with that state.
     *
     * @return array{deployment: Deployment, status: DeploymentStatus}|null
     */
    private function lastSuccessfulDeployment(Repository $repository): ?array
    {
        /** @var list<Deployment> $deployments */
        $deployments = $this->github->send(new ListDeployments($repository, self::ENVIRONMENT, self::DEPLOYMENTS_SCANNED))->dto();

        foreach ($deployments as $deployment) {
            /** @var list<DeploymentStatus> $statuses */
            $statuses = $this->github->send(new ListDeploymentStatuses($repository, $deployment->id))->dto();
            $current = $statuses[0] ?? null;

            if ($current?->succeeded() === true) {
                return ['deployment' => $deployment, 'status' => $current];
            }
        }

        return null;
    }

    /**
     * The client's name, from the title client@init writes in its README:
     * « # SuiteCRM de <Nom> ». Null without it (README missing or another title).
     */
    private function name(Repository $repository): ?string
    {
        try {
            /** @var string $readme */
            $readme = $this->github->send(new GetFileContent($repository, 'README.md'))->dto();
        } catch (NotFoundException) {
            return null;
        }

        return preg_match('/^# SuiteCRM de (.+)$/m', $readme, $matches) === 1 ? trim($matches[1]) : null;
    }

    private function variable(Repository $repository, string $name): ?string
    {
        try {
            /** @var string $value */
            $value = $this->github->send(new GetEnvironmentVariable($repository, self::ENVIRONMENT, $name))->dto();

            return $value === '' ? null : $value;
        } catch (NotFoundException) {
            return null;
        }
    }

    private function latestRelease(Repository $repository): ?Release
    {
        try {
            /** @var Release */
            return $this->github->send(new GetLatestRelease($repository))->dto();
        } catch (NotFoundException) {
            return null;
        }
    }
}
