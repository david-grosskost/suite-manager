<?php

namespace App\Actions\Clients\Creation;

use App\Actions\GitHub\SyncRepositorySettings;
use App\Exceptions\ClientStepFailed;
use App\Http\Integrations\GitHub\Data\Repository;
use App\Http\Integrations\GitHub\GitHubConnector;
use App\Http\Integrations\GitHub\Requests\CreateDeploymentBranchPolicy;
use App\Http\Integrations\GitHub\Requests\DeleteDeploymentBranchPolicy;
use App\Http\Integrations\GitHub\Requests\GetUser;
use App\Http\Integrations\GitHub\Requests\ListDeploymentBranchPolicies;
use App\Http\Integrations\GitHub\Requests\ListRulesets;
use App\Http\Integrations\GitHub\Requests\PutEnvironment;
use App\Http\Integrations\GitHub\Requests\SaveRuleset;
use App\Http\Integrations\GitHub\Requests\UpdateRepository;
use App\Models\Client;
use App\Models\Server;
use App\Support\Clients\ClientRepositorySettings;
use App\Support\GitHub\RepositorySettingsWriter;
use Illuminate\Container\Attributes\Config;
use RuntimeException;

/**
 * Step settings: the client's repository set as suitecrm-client-cyclo-simon
 * (ClientRepositorySettings), plus the App's variable and secret
 * (SyncRepositorySettings, on this repository only) and the OVH key of the
 * DNS (secrets OVH_*). Every setting is written to the same end each time: a
 * step run again redoes nothing that differs.
 *
 * A missing value (the OVH key in the .env, a server's host key) stops it
 * before anything is written, with what to do.
 */
final class ConfigureClientRepository
{
    /**
     * The secrets of the OVH key, by the .env setting they come from.
     */
    public const array OVH_SECRETS = [
        'OVH_APPLICATION_KEY' => 'application_key',
        'OVH_APPLICATION_SECRET' => 'application_secret',
        'OVH_CONSUMER_KEY' => 'consumer_key',
    ];

    public function __construct(
        private readonly GitHubConnector $github,
        private readonly RepositorySettingsWriter $writer,
        private readonly SyncRepositorySettings $syncAppSettings,
        #[Config('demos.domain')] private readonly string $domain,
        #[Config('services.github.production_reviewer')] private readonly ?string $reviewer,
    ) {}

    public function handle(Client $client): void
    {
        $settings = new ClientRepositorySettings($client, $this->domain);
        $ovh = $this->ovhSecrets();
        $variables = $settings->variables($this->standbyServers($client));

        if ($this->reviewer === null || $this->reviewer === '') {
            throw new ClientStepFailed(__('clients.creation.errors.reviewer'));
        }

        $repository = $client->gitHubRepository();

        $this->github->send(new UpdateRepository($repository, $settings->repositoryOptions()));
        $this->saveRulesets($repository, $settings->rulesets());

        /** @var int $reviewerId */
        $reviewerId = $this->github->send(new GetUser($this->reviewer))->dto();

        foreach ($settings->environments($reviewerId) as $environment => $wanted) {
            $this->github->send(new PutEnvironment($repository, $environment, $wanted['protection']));
            $this->savePolicies($repository, $environment, $wanted['policies']);

            foreach ($wanted['variables'] as $name => $value) {
                $this->writer->environmentVariable($repository, $environment, $name, $value);
            }
        }

        foreach ($variables as $name => $value) {
            $this->writer->variable($repository, $name, $value);
        }

        $app = $this->syncAppSettings->handleRepository($repository);

        if ($app->error !== null) {
            throw new RuntimeException($app->error);
        }

        foreach ($ovh as $name => $value) {
            $this->writer->secret($repository, $name, $value);
        }
    }

    /**
     * The OVH key from the .env, all three parts, or why not.
     *
     * @return array<string, string>
     */
    private function ovhSecrets(): array
    {
        $secrets = [];
        $missing = [];

        foreach (self::OVH_SECRETS as $secret => $setting) {
            $value = config("services.ovh.{$setting}");

            if (is_string($value) && $value !== '') {
                $secrets[$secret] = $value;
            } else {
                $missing[] = $secret;
            }
        }

        if ($missing !== []) {
            throw new ClientStepFailed(__('clients.creation.errors.ovh', ['keys' => implode(', ', $missing)]));
        }

        return $secrets;
    }

    /**
     * The other active servers that host productions: one of them takes the
     * production over if its server fails.
     *
     * @return list<Server>
     */
    private function standbyServers(Client $client): array
    {
        return array_values(Server::query()
            ->whereNull('retired_at')
            ->where('hosts_production', true)
            ->whereKeyNot($client->production_server_id)
            ->orderBy('name')
            ->get()
            ->all());
    }

    /**
     * @param  array<string, array<string, mixed>>  $rulesets  by name
     */
    private function saveRulesets(Repository $repository, array $rulesets): void
    {
        /** @var array<string, int> $existing */
        $existing = $this->github->send(new ListRulesets($repository))->dto();

        foreach ($rulesets as $name => $ruleset) {
            $this->github->send(new SaveRuleset($repository, $ruleset, $existing[$name] ?? null));
        }
    }

    /**
     * Exactly the branches and tags given; none: the environment has no
     * custom policy to keep.
     *
     * @param  list<array{type: 'branch'|'tag', name: string}>  $policies
     */
    private function savePolicies(Repository $repository, string $environment, array $policies): void
    {
        if ($policies === []) {
            return;
        }

        /** @var array<string, int> $existing */
        $existing = $this->github->send(new ListDeploymentBranchPolicies($repository, $environment))->dto();

        foreach ($policies as $policy) {
            $key = "{$policy['type']}:{$policy['name']}";

            if (isset($existing[$key])) {
                unset($existing[$key]);
            } else {
                $this->github->send(new CreateDeploymentBranchPolicy($repository, $environment, $policy['type'], $policy['name']));
            }
        }

        foreach ($existing as $id) {
            $this->github->send(new DeleteDeploymentBranchPolicy($repository, $environment, $id));
        }
    }
}
