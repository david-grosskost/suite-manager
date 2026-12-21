<?php

namespace App\Support\Clients;

use Carbon\CarbonImmutable;

/**
 * Where a client's production stands, as GitHub tells it: its repository
 * (suitecrm-client-<slug>), the address and server of its environment
 * production, the version deployed there, the latest release and the server
 * of its staging. Error: what could not be read at the last refresh.
 */
final readonly class ClientState
{
    public const string REPOSITORY_PREFIX = 'suitecrm-client-';

    /**
     * A client's slug in an address: lower-case letters, digits, dashes.
     */
    public const string SLUG_PATTERN = '[a-z0-9]+(?:-[a-z0-9]+)*';

    public function __construct(
        public string $repository,
        public string $htmlUrl,
        public ?string $appHost = null,
        public ?string $deployHost = null,
        /** @var list<string> the IPv4 addresses DEPLOY_HOST resolved to, for servers recorded by address */
        public array $deployAddresses = [],
        public ?string $deployedVersion = null,
        public ?CarbonImmutable $deployedAt = null,
        public ?string $environmentUrl = null,
        public ?string $latestRelease = null,
        public ?CarbonImmutable $releasedAt = null,
        public ?string $error = null,
        /** Its name, from the title of its README (« # SuiteCRM de <Nom> », client@init). */
        public ?string $name = null,
        /** DEPLOY_HOST of its environment staging: null without a staging. */
        public ?string $stagingDeployHost = null,
        /** @var list<string> the IPv4 addresses the staging's DEPLOY_HOST resolved to */
        public array $stagingDeployAddresses = [],
    ) {}

    /**
     * Plain values, as the snapshot of the client stores them (ClientSnapshot).
     *
     * @return array{repository: string, html_url: string, app_host: string|null, deploy_host: string|null, deploy_addresses: list<string>, deployed_version: string|null, deployed_at: string|null, environment_url: string|null, latest_release: string|null, released_at: string|null, error: string|null, name?: string|null, staging_deploy_host?: string|null, staging_deploy_addresses?: list<string>}
     */
    public function toArray(): array
    {
        return [
            'repository' => $this->repository,
            'html_url' => $this->htmlUrl,
            'app_host' => $this->appHost,
            'deploy_host' => $this->deployHost,
            'deploy_addresses' => $this->deployAddresses,
            'deployed_version' => $this->deployedVersion,
            'deployed_at' => $this->deployedAt?->toIso8601String(),
            'environment_url' => $this->environmentUrl,
            'latest_release' => $this->latestRelease,
            'released_at' => $this->releasedAt?->toIso8601String(),
            'error' => $this->error,
            'name' => $this->name,
            'staging_deploy_host' => $this->stagingDeployHost,
            'staging_deploy_addresses' => $this->stagingDeployAddresses,
        ];
    }

    /**
     * Back from toArray().
     *
     * @param  array{repository: string, html_url: string, app_host: string|null, deploy_host: string|null, deploy_addresses: list<string>, deployed_version: string|null, deployed_at: string|null, environment_url: string|null, latest_release: string|null, released_at: string|null, error: string|null, name?: string|null, staging_deploy_host?: string|null, staging_deploy_addresses?: list<string>}  $values
     */
    public static function fromArray(array $values): self
    {
        return new self(
            repository: $values['repository'],
            htmlUrl: $values['html_url'],
            appHost: $values['app_host'],
            deployHost: $values['deploy_host'],
            deployAddresses: $values['deploy_addresses'],
            deployedVersion: $values['deployed_version'],
            deployedAt: $values['deployed_at'] !== null ? CarbonImmutable::parse($values['deployed_at']) : null,
            environmentUrl: $values['environment_url'],
            latestRelease: $values['latest_release'],
            releasedAt: $values['released_at'] !== null ? CarbonImmutable::parse($values['released_at']) : null,
            error: $values['error'],
            name: $values['name'] ?? null,
            stagingDeployHost: $values['staging_deploy_host'] ?? null,
            stagingDeployAddresses: $values['staging_deploy_addresses'] ?? [],
        );
    }

    /**
     * The client's slug: the repository's name without suitecrm-client-.
     */
    public function slug(): string
    {
        return str_starts_with($this->repository, self::REPOSITORY_PREFIX)
            ? substr($this->repository, strlen(self::REPOSITORY_PREFIX))
            : $this->repository;
    }

    /**
     * The production's address: the one of its last deployment, else APP_HOST.
     */
    public function productionUrl(): ?string
    {
        return $this->environmentUrl ?? ($this->appHost !== null ? "https://{$this->appHost}" : null);
    }

    /**
     * Whether the latest release is newer than the version deployed: compared
     * as versions (vX.Y.Z), or by date when one of them is not a version (a
     * branch deployed). False when the production was never deployed.
     */
    public function releaseIsNewer(): bool
    {
        if ($this->latestRelease === null || $this->deployedVersion === null) {
            return false;
        }

        $release = self::version($this->latestRelease);
        $deployed = self::version($this->deployedVersion);

        if ($release !== null && $deployed !== null) {
            return version_compare($release, $deployed, '>');
        }

        return $this->releasedAt !== null && $this->deployedAt !== null && $this->releasedAt->greaterThan($this->deployedAt);
    }

    /**
     * X.Y.Z out of vX.Y.Z, or null for anything else.
     */
    private static function version(string $tag): ?string
    {
        return preg_match('/^v?(\d+\.\d+\.\d+)$/', $tag, $matches) === 1 ? $matches[1] : null;
    }
}
