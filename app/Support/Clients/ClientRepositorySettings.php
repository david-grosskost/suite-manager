<?php

namespace App\Support\Clients;

use App\Exceptions\ClientStepFailed;
use App\Models\Client;
use App\Models\Server;

/**
 * What a client repository is set to, as docs/reglages-github.md of the devkit
 * and suitecrm-client-template: squash merges only, the rules of main and of the tags,
 * the environments production (a reviewer; tags v* and main), staging and support
 * (main only, no reviewer), and their variables.
 */
final readonly class ClientRepositorySettings
{
    /**
     * The user the workflows connect as, on every server.
     */
    public const string DEPLOY_USER = 'deploy';

    /**
     * GitHub Actions, the app whose checks main requires.
     */
    private const int ACTIONS_APP_ID = 15368;

    public function __construct(
        private Client $client,
        private string $domain,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function repositoryOptions(): array
    {
        return [
            'allow_squash_merge' => true,
            'allow_merge_commit' => false,
            'allow_rebase_merge' => false,
            'allow_auto_merge' => false,
            'delete_branch_on_merge' => true,
            'squash_merge_commit_title' => 'PR_TITLE',
            'squash_merge_commit_message' => 'PR_BODY',
        ];
    }

    /**
     * By name.
     *
     * @return array<string, array<string, mixed>>
     */
    public function rulesets(): array
    {
        return [
            'main' => [
                'name' => 'main',
                'target' => 'branch',
                'enforcement' => 'active',
                'conditions' => ['ref_name' => ['include' => ['~DEFAULT_BRANCH'], 'exclude' => []]],
                'bypass_actors' => [],
                'rules' => [
                    ['type' => 'deletion'],
                    ['type' => 'non_fast_forward'],
                    ['type' => 'pull_request', 'parameters' => [
                        'required_approving_review_count' => 0,
                        'dismiss_stale_reviews_on_push' => false,
                        'require_code_owner_review' => false,
                        'require_last_push_approval' => false,
                        'required_review_thread_resolution' => false,
                        'allowed_merge_methods' => ['squash'],
                    ]],
                    ['type' => 'required_status_checks', 'parameters' => [
                        'strict_required_status_checks_policy' => false,
                        'do_not_enforce_on_create' => false,
                        'required_status_checks' => [
                            ['context' => 'checks / commit-msg', 'integration_id' => self::ACTIONS_APP_ID],
                            ['context' => 'checks / quality', 'integration_id' => self::ACTIONS_APP_ID],
                            ['context' => 'regression / regression', 'integration_id' => self::ACTIONS_APP_ID],
                        ],
                    ]],
                ],
            ],
            'tags' => [
                'name' => 'tags',
                'target' => 'tag',
                'enforcement' => 'active',
                'conditions' => ['ref_name' => ['include' => ['refs/tags/v*'], 'exclude' => []]],
                'bypass_actors' => [],
                'rules' => [['type' => 'non_fast_forward'], ['type' => 'update']],
            ],
        ];
    }

    /**
     * Each environment: its protection (PUT), the branches or tags allowed
     * (none: any) and its variables.
     *
     * @return array<string, array{protection: array<string, mixed>, policies: list<array{type: 'branch'|'tag', name: string}>, variables: array<string, string>}>
     */
    public function environments(int $reviewerId): array
    {
        $production = $this->client->productionServer;
        $staging = $this->client->stagingServer;
        $productionVariables = [
            'APP_SLUG' => $this->client->slug,
            'APP_HOST' => "{$this->client->slug}.{$this->domain}",
            'DEPLOY_HOST' => $production->host,
        ];
        $custom = ['protected_branches' => false, 'custom_branch_policies' => true];

        return [
            'production' => [
                'protection' => [
                    'reviewers' => [['type' => 'User', 'id' => $reviewerId]],
                    'prevent_self_review' => false,
                    'deployment_branch_policy' => $custom,
                ],
                // Releases deploy from their tag; « Installer des extensions » and
                // « Déménager » run from main. The reviewer approves either way.
                'policies' => [['type' => 'tag', 'name' => 'v*'], ['type' => 'branch', 'name' => 'main']],
                'variables' => $productionVariables,
            ],
            'staging' => [
                'protection' => ['reviewers' => [], 'deployment_branch_policy' => null],
                'policies' => [],
                'variables' => [
                    'APP_SLUG' => "staging-{$this->client->slug}",
                    'APP_HOST' => "staging-{$this->client->slug}.{$this->domain}",
                    'DEPLOY_HOST' => $staging->host,
                ],
            ],
            // A copy of the production for one computer, without waiting for
            // anyone: from main only.
            'support' => [
                'protection' => ['reviewers' => [], 'deployment_branch_policy' => $custom],
                'policies' => [['type' => 'branch', 'name' => 'main']],
                'variables' => $productionVariables,
            ],
        ];
    }

    /**
     * The repository's variables.
     *
     * @return array<string, string>
     */
    public function variables(): array
    {
        return array_filter([
            'DEPLOY_USER' => self::DEPLOY_USER,
            'DEPLOY_KNOWN_HOSTS' => $this->knownHosts(),
            // The demo's server when « Passer en prod » is not told it.
            'DEMO_DEPLOY_HOST' => $this->client->demo?->server->host,
        ], fn (?string $value): bool => $value !== null);
    }

    /**
     * One known_hosts line per server its workflows may reach, each once: the
     * production, the staging, the servers that could take the production
     * over (secours), the demo's. DEPLOY_KNOWN_HOSTS, and the servers that
     * authorize its deploy key.
     */
    public function knownHosts(): string
    {
        $lines = [];

        foreach ($this->servers() as $server) {
            if (trim($server->ssh_host_key) === '') {
                throw new ClientStepFailed(__('clients.creation.errors.host_key', ['server' => $server->name]));
            }

            $lines[mb_strtolower($server->host)] = "{$server->host} ".trim($server->ssh_host_key);
        }

        return implode("\n", $lines);
    }

    /**
     * @return list<Server>
     */
    private function servers(): array
    {
        $servers = [$this->client->productionServer, $this->client->stagingServer, ...$this->standbyServers()];
        $demoServer = $this->client->demo?->server;

        if ($demoServer !== null) {
            $servers[] = $demoServer;
        }

        return $servers;
    }

    /**
     * The other servers that host productions: the suite-manager does
     * not record which one backs up which (the server repository's copies go
     * both ways between the two VPS), so all of them.
     *
     * @return list<Server>
     */
    private function standbyServers(): array
    {
        return array_values(Server::query()
            ->where('hosts_production', true)
            ->whereKeyNot($this->client->production_server_id)
            ->orderBy('name')
            ->get()
            ->all());
    }
}
