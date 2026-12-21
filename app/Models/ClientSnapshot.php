<?php

namespace App\Models;

use App\Support\Clients\ClientState;
use Carbon\CarbonImmutable;
use Database\Factories\ClientSnapshotFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * What GitHub last said about a client's repository (RefreshClientSnapshots):
 * the clients list and a client's page read it, never GitHub itself. One row
 * per suitecrm-client-* repository, created by the suite-manager or not.
 *
 * @property int $id
 * @property string $repository suitecrm-client-atelier-martin
 * @property string $html_url
 * @property string|null $name from the title of its README
 * @property string|null $app_host
 * @property string|null $deploy_host DEPLOY_HOST of its environment production
 * @property list<string> $deploy_addresses the IPv4 addresses DEPLOY_HOST resolved to
 * @property string|null $staging_deploy_host DEPLOY_HOST of its environment staging, null without one
 * @property list<string> $staging_deploy_addresses the IPv4 addresses that one resolved to
 * @property string|null $deployed_version
 * @property Carbon|null $deployed_at
 * @property string|null $environment_url
 * @property string|null $latest_release
 * @property Carbon|null $released_at
 * @property string|null $error why the last refresh could not read it (the other values are older)
 * @property Carbon $created_at
 * @property Carbon $updated_at when it was last refreshed
 */
#[Fillable([
    'repository', 'html_url', 'name', 'app_host', 'deploy_host', 'deploy_addresses', 'staging_deploy_host', 'staging_deploy_addresses',
    'deployed_version', 'deployed_at', 'environment_url', 'latest_release', 'released_at', 'error',
])]
class ClientSnapshot extends Model
{
    /** @use HasFactory<ClientSnapshotFactory> */
    use HasFactory;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'deploy_addresses' => 'array',
            'staging_deploy_addresses' => 'array',
            'deployed_at' => 'datetime',
            'released_at' => 'datetime',
        ];
    }

    public function toState(): ClientState
    {
        return new ClientState(
            repository: $this->repository,
            htmlUrl: $this->html_url,
            appHost: $this->app_host,
            deployHost: $this->deploy_host,
            deployAddresses: $this->deploy_addresses,
            deployedVersion: $this->deployed_version,
            deployedAt: $this->deployed_at !== null ? CarbonImmutable::instance($this->deployed_at) : null,
            environmentUrl: $this->environment_url,
            latestRelease: $this->latest_release,
            releasedAt: $this->released_at !== null ? CarbonImmutable::instance($this->released_at) : null,
            error: $this->error,
            name: $this->name,
            stagingDeployHost: $this->staging_deploy_host,
            stagingDeployAddresses: $this->staging_deploy_addresses,
        );
    }
}
