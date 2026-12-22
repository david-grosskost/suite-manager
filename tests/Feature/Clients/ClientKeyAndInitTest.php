<?php

use App\Enums\ClientRunStatus;
use App\Enums\ClientStep;
use App\Enums\ClientStepStatus;
use App\Http\Integrations\GitHub\Auth\GitHubCredentials;
use App\Http\Integrations\GitHub\Requests\DispatchWorkflow;
use App\Http\Integrations\GitHub\Requests\GetFileContent;
use App\Http\Integrations\GitHub\Requests\GetPullRequest;
use App\Http\Integrations\GitHub\Requests\GetReleaseByTag;
use App\Http\Integrations\GitHub\Requests\GetRepositoryPublicKey;
use App\Http\Integrations\GitHub\Requests\GetRepositorySecret;
use App\Http\Integrations\GitHub\Requests\GetWorkflowRun;
use App\Http\Integrations\GitHub\Requests\ListCheckRuns;
use App\Http\Integrations\GitHub\Requests\ListPullRequests;
use App\Http\Integrations\GitHub\Requests\ListWorkflowRuns;
use App\Http\Integrations\GitHub\Requests\MergePullRequest;
use App\Http\Integrations\GitHub\Requests\PutRepositorySecret;
use App\Jobs\PrepareClient;
use App\Models\Client;
use App\Models\Demo;
use App\Models\Server;
use App\Models\User;
use App\Support\Clients\DeployKeyPair;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Saloon\Http\Faking\MockClient;
use Saloon\Http\Faking\MockResponse;
use Saloon\Http\PendingRequest;
use Tests\Fakes\FakeGitHubCredentials;

/*
 * The steps key and init of a client's creation, lot 6: its deploy key sealed
 * into DEPLOY_SSH_KEY and authorized by the core's « Autoriser une clé », then
 * « Initialiser le client » and the merge of its pull request chore/init once
 * every check is green. GitHub is a MockClient whose answers each test sets in
 * $this->gitHub (state read at each request).
 */

beforeEach(function (): void {
    $this->app->instance(GitHubCredentials::class, new FakeGitHubCredentials);
    config(['services.github.owner' => 'example', 'demos.domain' => 'example.com']);
    Storage::fake('public');

    $this->secretBox = sodium_crypto_box_keypair();
    $this->admin = User::factory()->administrator()->create();
    $demoServer = Server::factory()->create(['host' => 'demo.example.com', 'ssh_host_key' => 'ssh-ed25519 AAAAdemo']);
    $production = Server::factory()->create(['name' => 'vps-a', 'host' => 'prod.example.com', 'hosts_production' => true, 'ssh_host_key' => 'ssh-ed25519 AAAAprod']);
    $staging = Server::factory()->create(['host' => 'staging.example.com', 'hosts_staging' => true, 'ssh_host_key' => 'ssh-ed25519 AAAAstaging']);
    // The other production server, that could take the production over.
    Server::factory()->create(['name' => 'vps-b', 'host' => 'standby.example.com', 'hosts_production' => true, 'ssh_host_key' => 'ssh-ed25519 AAAAstandby']);

    Storage::disk('public')->put('logos/atelier.png', 'png');
    $this->demo = Demo::factory()->ready()->withExtensions(['pwa', 'custom-theme'])->create([
        'client_name' => 'Atelier Martin', 'slug' => 'atelier-martin', 'server_id' => $demoServer->id, 'user_id' => $this->admin->id,
        'logo_url' => Storage::disk('public')->url('logos/atelier.png'),
    ]);

    $this->client = Client::factory()->create([
        'name' => 'Atelier Martin',
        'demo_id' => $this->demo->id,
        'production_server_id' => $production->id,
        'staging_server_id' => $staging->id,
        'user_id' => $this->admin->id,
        'step' => ClientStep::Key,
        'steps' => [
            'repository' => ['status' => 'done', 'started_at' => null, 'completed_at' => null],
            'settings' => ['status' => 'done', 'started_at' => null, 'completed_at' => null],
        ],
    ]);

    // What GitHub answers, changed by the tests.
    $this->gitHub = (object) [
        'secret' => false,
        'runs' => [],
        'env' => "APP_NAME=Template\nAPP_SLUG=client-template\n",
        'pullRequests' => [],
        'checks' => [],
        'mergeable' => 'clean',
        'nextRun' => 700,
    ];
    $state = $this->gitHub;

    $this->mock = MockClient::global([
        GetRepositorySecret::class => fn (): MockResponse => $state->secret
            ? MockResponse::make(['name' => 'DEPLOY_SSH_KEY', 'updated_at' => '2026-12-18T09:00:00Z'])
            : MockResponse::make(['message' => 'Not Found'], 404),
        GetRepositoryPublicKey::class => MockResponse::make(['key_id' => 'k1', 'key' => base64_encode(sodium_crypto_box_publickey($this->secretBox))]),
        PutRepositorySecret::class => function () use ($state): MockResponse {
            $state->secret = true;

            return MockResponse::make([], 201);
        },
        DispatchWorkflow::class => function (PendingRequest $request) use ($state): MockResponse {
            $id = $state->nextRun++;
            $state->runs[$id] = 'queued';
            $repository = str_contains($request->getUrl(), 'suitecrm-core') ? 'suitecrm-core' : 'suitecrm-client-atelier-martin';

            return MockResponse::make(['workflow_run_id' => $id, 'html_url' => "https://github.com/example/{$repository}/actions/runs/{$id}"]);
        },
        GetWorkflowRun::class => function (PendingRequest $request) use ($state): MockResponse {
            $id = (int) basename($request->getUrl());
            [$status, $conclusion] = match ($state->runs[$id] ?? 'queued') {
                'success' => ['completed', 'success'],
                'failure' => ['completed', 'failure'],
                default => [$state->runs[$id], null],
            };

            return MockResponse::make([
                'id' => $id, 'name' => 'run', 'status' => $status, 'conclusion' => $conclusion,
                'html_url' => "https://github.com/example/runs/{$id}", 'created_at' => '2026-12-18T09:00:00Z',
            ]);
        },
        GetFileContent::class => fn (): MockResponse => MockResponse::make(['content' => base64_encode($state->env)]),
        ListPullRequests::class => fn (): MockResponse => MockResponse::make($state->pullRequests),
        GetPullRequest::class => fn (): MockResponse => MockResponse::make([
            ...$state->pullRequests[0], 'mergeable_state' => $state->mergeable,
        ]),
        ListCheckRuns::class => fn (): MockResponse => MockResponse::make(['total_count' => count($state->checks), 'check_runs' => $state->checks]),
        // The step release next (lot 7): no release yet, it waits.
        GetReleaseByTag::class => MockResponse::make(['message' => 'Not Found'], 404),
        ListWorkflowRuns::class => MockResponse::make(['total_count' => 0, 'workflow_runs' => []]),
        MergePullRequest::class => function () use ($state): MockResponse {
            $state->pullRequests = [];
            $state->env = "APP_NAME=Atelier Martin\nAPP_SLUG=atelier-martin\n";

            return MockResponse::make(['merged' => true, 'sha' => 'merged-sha']);
        },
    ]);
});

afterEach(function (): void {
    MockClient::destroyGlobal();
});

function prepare(Client $client): Client
{
    app()->call([new PrepareClient($client), 'handle']);

    return $client->refresh();
}

/**
 * @param  class-string  $class
 * @return list<array{url: string, body: array<string, mixed>}>
 */
function sentTo(MockClient $gitHub, string $class): array
{
    $sent = [];

    foreach ($gitHub->getRecordedResponses() as $response) {
        $pending = $response->getPendingRequest();

        if ($pending->getRequest() instanceof $class) {
            $body = $pending->body()?->all();
            $sent[] = ['url' => $pending->getUrl(), 'body' => is_array($body) ? $body : []];
        }
    }

    return $sent;
}

function initPullRequest(): array
{
    return [
        'number' => 1, 'title' => 'chore: initialize Atelier Martin', 'body' => '', 'user' => ['login' => 'suite-manager[bot]'],
        'head' => ['sha' => 'init-sha'], 'html_url' => 'https://github.com/example/suitecrm-client-atelier-martin/pull/1',
    ];
}

function greenChecks(): array
{
    return [
        ['name' => 'checks / commit-msg', 'status' => 'completed', 'conclusion' => 'success'],
        ['name' => 'checks / quality', 'status' => 'completed', 'conclusion' => 'success'],
    ];
}

describe('the step key', function (): void {
    it('seals the new private key into DEPLOY_SSH_KEY only once the servers accept it, then keeps only the public one', function (): void {
        $logged = [];
        Event::listen(MessageLogged::class, function (MessageLogged $event) use (&$logged): void {
            $logged[] = $event->message.json_encode($event->context);
        });

        // While « Autoriser une clé » waits: no secret, the private key encrypted.
        $client = prepare($this->client);
        expect(sentTo($this->mock, PutRepositorySecret::class))->toBe([])
            ->and($client->pending_deploy_key)->toStartWith('-----BEGIN '.DeployKeyPair::LABEL)
            ->and(DB::table('clients')->value('pending_deploy_key'))->not->toContain('PRIVATE KEY');

        $this->gitHub->runs[700] = 'success';
        $client = prepare($client);

        $secret = sentTo($this->mock, PutRepositorySecret::class);
        expect($secret)->toHaveCount(1)
            ->and($secret[0]['url'])->toEndWith('/repos/example/suitecrm-client-atelier-martin/actions/secrets/DEPLOY_SSH_KEY')
            ->and($secret[0]['body']['key_id'])->toBe('k1');

        $privateKey = sodium_crypto_box_seal_open(base64_decode($secret[0]['body']['encrypted_value']), $this->secretBox);
        expect($privateKey)->toStartWith('-----BEGIN '.DeployKeyPair::LABEL."-----\n")
            ->toEndWith('-----END '.DeployKeyPair::LABEL."-----\n")
            ->and($client->deploy_public_key)->toMatch('#^ssh-ed25519 AAAAC3NzaC1lZDI1NTE5AAAAI[A-Za-z0-9+/]{43}$#')
            ->and($client->pending_deploy_key)->toBeNull();

        // Once written, the private key's body is nowhere: not in the database, not in the logs.
        $body = substr(str_replace("\n", '', explode('-----', $privateKey)[2]), 100, 40);
        foreach (['clients', 'jobs', 'failed_jobs', 'cache'] as $table) {
            expect(json_encode(DB::table($table)->get()))->not->toContain($body)->not->toContain('PRIVATE KEY');
        }
        expect(implode("\n", $logged))->not->toContain($body)->not->toContain('PRIVATE KEY');
    });

    it('writes the private key in the OpenSSH format, matching its public key', function (): void {
        $key = DeployKeyPair::generate();
        $text = $key->privateKey('suitecrm-client-atelier-martin');
        $blob = base64_decode(str_replace("\n", '', substr($text, 36, -35)), true);
        $publicBlob = base64_decode(explode(' ', $key->publicKey())[1]);

        // openssh-key-v1, cipher and kdf none, one key: its public blob, then the private part.
        expect($blob)->toStartWith("openssh-key-v1\0\0\0\0\4none\0\0\0\4none\0\0\0\0\0\0\0\1")
            ->and(substr($blob, 39, 4 + strlen($publicBlob)))->toBe(pack('N', strlen($publicBlob)).$publicBlob)
            ->and($blob)->toContain('suitecrm-client-atelier-martin')
            ->and(strlen($publicBlob))->toBe(51);

        // The private part: the same check number twice, padded to 8.
        $private = substr($blob, 43 + strlen($publicBlob) + 4);
        expect(substr($private, 0, 4))->toBe(substr($private, 4, 4))
            ->and(strlen($private) % 8)->toBe(0);
    });

    it('launches « Autoriser une clé » of the core with every server, each once', function (): void {
        $client = prepare($this->client);

        $dispatched = sentTo($this->mock, DispatchWorkflow::class);
        expect($dispatched)->toHaveCount(1)
            ->and($dispatched[0]['url'])->toEndWith('/repos/example/suitecrm-core/actions/workflows/authorize-key.yml/dispatches')
            ->and($dispatched[0]['body']['ref'])->toBe('main')
            ->and($dispatched[0]['body']['inputs'])->toBe([
                'mode' => 'authorize',
                'repository' => 'suitecrm-client-atelier-martin',
                'public_key' => $client->deploy_public_key,
                'servers' => "prod.example.com ssh-ed25519 AAAAprod\nstaging.example.com ssh-ed25519 AAAAstaging\nstandby.example.com ssh-ed25519 AAAAstandby\ndemo.example.com ssh-ed25519 AAAAdemo",
            ])
            ->and($client->step)->toBe(ClientStep::Key)
            ->and($client->stepStatus(ClientStep::Key))->toBe(ClientStepStatus::Running)
            ->and($client->run_status)->toBe(ClientRunStatus::Queued)
            ->and($client->run_url)->toBe('https://github.com/example/suitecrm-core/actions/runs/700');
    });

    it('shows the wait for David\'s approval, then goes on once the run succeeded', function (): void {
        $client = prepare($this->client);
        $this->gitHub->runs[700] = 'waiting';
        $client = prepare($client);

        expect($client->run_status)->toBe(ClientRunStatus::Waiting)
            ->and($client->stepStatus(ClientStep::Key))->toBe(ClientStepStatus::Running)
            // The client's workflows keep a key the servers accept meanwhile.
            ->and(sentTo($this->mock, PutRepositorySecret::class))->toBe([]);

        $this->actingAs($this->admin)
            ->get(route('clients.show', 'atelier-martin'))
            ->assertInertia(fn (Assert $page) => $page
                ->component('Clients/Creation')
                ->where('client.waiting_approval', true)
                ->where('client.run_url', 'https://github.com/example/runs/700')
                ->where('client.working', true));

        $this->gitHub->runs[700] = 'success';
        $client = prepare($client);

        expect($client->key_authorized_at)->not->toBeNull()
            ->and($client->stepStatus(ClientStep::Key))->toBe(ClientStepStatus::Done)
            ->and($client->step)->toBe(ClientStep::Init)
            // One key only: the run was followed, not launched again.
            ->and(sentTo($this->mock, PutRepositorySecret::class))->toHaveCount(1);
    });

    it('fails with the run\'s link, then « Relancer » makes a new key', function (): void {
        $client = prepare($this->client);
        $firstKey = $client->deploy_public_key;
        $this->gitHub->runs[700] = 'failure';
        $client = prepare($client);

        expect($client->hasFailed())->toBeTrue()
            ->and($client->failure)->toContain('L’autorisation de la clé n’a pas abouti')
            ->and($client->run_url)->toBe('https://github.com/example/runs/700');

        $this->actingAs($this->admin)->post(route('clients.retry', $client))->assertRedirect();
        $client = prepare($client);

        $dispatched = sentTo($this->mock, DispatchWorkflow::class);
        expect($client->hasFailed())->toBeFalse()
            ->and($client->deploy_public_key)->not->toBe($firstKey)
            // Never accepted by the servers: never written.
            ->and(sentTo($this->mock, PutRepositorySecret::class))->toBe([])
            ->and($dispatched)->toHaveCount(2)
            ->and($dispatched[1]['body']['inputs']['public_key'])->toBe($client->deploy_public_key)
            ->and($client->run_url)->toBe('https://github.com/example/runs/701');
    });

    it('keeps the key the servers accepted when its secret could not be written, and writes it on « Relancer »', function (): void {
        prepare($this->client);
        $publicKey = $this->client->refresh()->deploy_public_key;
        $this->gitHub->runs[700] = 'success';
        $this->client->update(['run_status' => ClientRunStatus::Success]);

        prepare($this->client);

        $this->mock->assertSentCount(1, PutRepositorySecret::class);
        expect($this->client->refresh()->deploy_public_key)->toBe($publicKey)
            ->and($this->client->pending_deploy_key)->toBeNull()
            ->and($this->client->key_authorized_at)->not->toBeNull();
    });

    it('skips a key already authorized whose secret is there', function (): void {
        $this->client->update(['key_authorized_at' => now(), 'deploy_public_key' => 'ssh-ed25519 AAAAold']);
        $this->gitHub->secret = true;

        $client = prepare($this->client);

        expect($client->stepStatus(ClientStep::Key))->toBe(ClientStepStatus::Done)
            ->and($client->deploy_public_key)->toBe('ssh-ed25519 AAAAold')
            ->and(sentTo($this->mock, PutRepositorySecret::class))->toBe([])
            ->and(collect(sentTo($this->mock, DispatchWorkflow::class))->pluck('url')->filter(fn (string $url): bool => str_contains($url, 'suitecrm-core')))->toBeEmpty();
    });
});

describe('the step init', function (): void {
    beforeEach(function (): void {
        $this->client->update([
            'step' => ClientStep::Init,
            'key_authorized_at' => now(),
            'steps' => [...$this->client->steps, 'key' => ['status' => 'done', 'started_at' => null, 'completed_at' => null]],
        ]);
        $this->gitHub->secret = true;
    });

    it('launches « Initialiser le client » with the demo\'s extensions and logo', function (): void {
        $client = prepare($this->client);

        $dispatched = sentTo($this->mock, DispatchWorkflow::class);
        expect($dispatched)->toHaveCount(1)
            ->and($dispatched[0]['url'])->toEndWith('/repos/example/suitecrm-client-atelier-martin/actions/workflows/init.yml/dispatches')
            ->and($dispatched[0]['body']['inputs'])->toBe([
                'client' => 'Atelier Martin',
                'extensions' => 'pwa custom-theme',
                'logo_url' => Storage::disk('public')->url('logos/atelier.png'),
            ])
            ->and($client->step)->toBe(ClientStep::Init)
            ->and($client->run_status)->toBe(ClientRunStatus::Queued);
    });

    it('sends no logo once its file is gone', function (): void {
        Storage::disk('public')->delete('logos/atelier.png');

        prepare($this->client);

        expect(sentTo($this->mock, DispatchWorkflow::class)[0]['body']['inputs']['logo_url'])->toBe('');
    });

    it('finds the pull request, and merges it once every check is green', function (): void {
        $client = prepare($this->client);
        $this->gitHub->runs[700] = 'success';
        $this->gitHub->pullRequests = [initPullRequest()];
        $this->gitHub->checks = [['name' => 'checks / quality', 'status' => 'in_progress', 'conclusion' => null]];

        $client = prepare($client);

        expect(sentTo($this->mock, MergePullRequest::class))->toBe([])
            ->and($client->pull_request_url)->toBe('https://github.com/example/suitecrm-client-atelier-martin/pull/1')
            ->and($client->stepStatus(ClientStep::Init))->toBe(ClientStepStatus::Running);

        $this->gitHub->checks = greenChecks();
        $client = prepare($client);

        $merged = sentTo($this->mock, MergePullRequest::class);
        expect($merged)->toHaveCount(1)
            ->and($merged[0]['url'])->toEndWith('/repos/example/suitecrm-client-atelier-martin/pulls/1/merge')
            ->and($merged[0]['body'])->toBe(['merge_method' => 'squash', 'sha' => 'init-sha'])
            ->and($client->stepStatus(ClientStep::Init))->toBe(ClientStepStatus::Done)
            ->and($client->step)->toBe(ClientStep::Release);

        $this->actingAs($this->admin)
            ->get(route('clients.show', 'atelier-martin'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('client.step', 'release')
                ->where('client.pull_request_url', null)
                ->where('client.working', true));
    });

    it('does not merge a pull request with a red check, and reads its checks again on « Relancer »', function (): void {
        $this->gitHub->pullRequests = [initPullRequest()];
        $this->gitHub->checks = [
            ['name' => 'checks / commit-msg', 'status' => 'completed', 'conclusion' => 'success'],
            ['name' => 'checks / quality', 'status' => 'completed', 'conclusion' => 'failure'],
        ];

        $client = prepare($this->client);

        expect(sentTo($this->mock, MergePullRequest::class))->toBe([])
            ->and($client->hasFailed())->toBeTrue()
            ->and($client->failure)->toContain('checks / quality (failure)')
            ->and($client->pull_request_url)->toBe('https://github.com/example/suitecrm-client-atelier-martin/pull/1');

        $this->gitHub->checks = greenChecks();
        $this->actingAs($this->admin)->post(route('clients.retry', $client));
        $client = prepare($client);

        expect(sentTo($this->mock, MergePullRequest::class))->toHaveCount(1)
            ->and(sentTo($this->mock, DispatchWorkflow::class))->toBe([])
            ->and($client->step)->toBe(ClientStep::Release);
    });

    it('fails with the run\'s link when the initialization fails', function (): void {
        $client = prepare($this->client);
        $this->gitHub->runs[700] = 'failure';

        $client = prepare($client);

        expect($client->hasFailed())->toBeTrue()
            ->and($client->failure)->toContain('L’initialisation n’a pas abouti')
            ->and($client->run_url)->toBe('https://github.com/example/runs/700');
    });

    it('skips a repository already initialized, its pull request merged', function (): void {
        $this->gitHub->env = "APP_SLUG=atelier-martin\n";

        $client = prepare($this->client);

        expect($client->step)->toBe(ClientStep::Release)
            ->and(sentTo($this->mock, DispatchWorkflow::class))->toBe([])
            ->and(sentTo($this->mock, MergePullRequest::class))->toBe([]);
    });
});
