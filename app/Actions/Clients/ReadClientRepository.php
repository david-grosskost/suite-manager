<?php

namespace App\Actions\Clients;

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
use Saloon\Exceptions\Request\Statuses\NotFoundException;

/**
 * Where one client's production stands, read in GitHub: about ten requests
 * (deployments, variables, latest release, README). Only the background
 * refresh calls it (RefreshClientSnapshots): the pages read the snapshots.
 * Any failure of GitHub throws.
 */
final class ReadClientRepository
{
    public const string ENVIRONMENT = 'production';

    public const string STAGING_ENVIRONMENT = 'staging';

    /**
     * Deployments looked at to find the last one that succeeded.
     */
    private const int DEPLOYMENTS_SCANNED = 10;

    public function __construct(
        private readonly GitHubConnector $github,
        private readonly HostResolver $resolver,
    ) {}

    public function handle(InstallationRepository $installed): ClientState
    {
        $repository = $installed->repository;
        $deployment = $this->lastSuccessfulDeployment($repository);
        $release = $this->latestRelease($repository);
        $deployHost = $this->variable($repository, self::ENVIRONMENT, 'DEPLOY_HOST');
        $stagingDeployHost = $this->variable($repository, self::STAGING_ENVIRONMENT, 'DEPLOY_HOST');

        return new ClientState(
            repository: $repository->name,
            htmlUrl: $installed->htmlUrl,
            appHost: $this->variable($repository, self::ENVIRONMENT, 'APP_HOST'),
            deployHost: $deployHost,
            deployAddresses: $deployHost !== null ? $this->resolver->addresses($deployHost) : [],
            deployedVersion: $deployment['deployment']->ref ?? null,
            deployedAt: $deployment['status']->createdAt ?? null,
            environmentUrl: $deployment['status']->environmentUrl ?? null,
            latestRelease: $release?->tag,
            releasedAt: $release?->publishedAt,
            name: $this->name($repository),
            stagingDeployHost: $stagingDeployHost,
            stagingDeployAddresses: $stagingDeployHost !== null ? $this->resolver->addresses($stagingDeployHost) : [],
        );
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

    /**
     * A variable of one environment; null when it, or the environment, is missing.
     */
    private function variable(Repository $repository, string $environment, string $name): ?string
    {
        try {
            /** @var string $value */
            $value = $this->github->send(new GetEnvironmentVariable($repository, $environment, $name))->dto();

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
