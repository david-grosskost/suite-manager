<?php

use App\Enums\ClientStep;
use App\Enums\ClientStepStatus;
use App\Enums\PermissionName;
use App\Http\Integrations\GitHub\Auth\GitHubCredentials;
use App\Http\Integrations\GitHub\Requests\CreateDeploymentBranchPolicy;
use App\Http\Integrations\GitHub\Requests\CreateRepositoryFromTemplate;
use App\Http\Integrations\GitHub\Requests\CreateRepositoryVariable;
use App\Http\Integrations\GitHub\Requests\DeleteDeploymentBranchPolicy;
use App\Http\Integrations\GitHub\Requests\DispatchWorkflow;
use App\Http\Integrations\GitHub\Requests\GetEnvironmentVariable;
use App\Http\Integrations\GitHub\Requests\GetRepository;
use App\Http\Integrations\GitHub\Requests\GetRepositoryPublicKey;
use App\Http\Integrations\GitHub\Requests\GetRepositorySecret;
use App\Http\Integrations\GitHub\Requests\GetRepositoryVariable;
use App\Http\Integrations\GitHub\Requests\GetUser;
use App\Http\Integrations\GitHub\Requests\ListDeploymentBranchPolicies;
use App\Http\Integrations\GitHub\Requests\ListInstallationRepositories;
use App\Http\Integrations\GitHub\Requests\ListRulesets;
use App\Http\Integrations\GitHub\Requests\PutEnvironment;
use App\Http\Integrations\GitHub\Requests\PutRepositorySecret;
use App\Http\Integrations\GitHub\Requests\SaveEnvironmentVariable;
use App\Http\Integrations\GitHub\Requests\SaveRuleset;
use App\Http\Integrations\GitHub\Requests\UpdateRepository;
use App\Jobs\PrepareClient;
use App\Models\Client;
use App\Models\Demo;
use App\Models\Server;
use App\Models\User;
use App\Support\Clients\HostResolver;
use Illuminate\Support\Facades\Queue;
use Inertia\Testing\AssertableInertia as Assert;
use Saloon\Enums\Method;
use Saloon\Exceptions\Request\RequestException;
use Saloon\Http\Faking\MockClient;
use Saloon\Http\Faking\MockResponse;
use Saloon\Http\PendingRequest;
use Tests\Fakes\FakeGitHubCredentials;
use Tests\Fakes\FakeHostResolver;

/*
 * « Passer en prod » from a ready demo, lot 5: the client's repository
 * created from the template, then set as suitecrm-client-cyclo-simon. Each
 * step runs again after a failure without redoing what is done. GitHub is a
 * MockClient.
 */

beforeEach(function (): void {
    $this->app->instance(GitHubCredentials::class, new FakeGitHubCredentials);
    $this->app->instance(HostResolver::class, new FakeHostResolver);

    $key = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
    openssl_pkey_export($key, $pem);
    $this->keyPath = sys_get_temp_dir().'/github-app-client-test-'.bin2hex(random_bytes(6)).'.pem';
    file_put_contents($this->keyPath, $pem);

    config([
        'services.github.owner' => 'example',
        'services.github.production_reviewer' => 'reviewer',
        'services.github.app.client_id' => 'Iv23-test-client-id',
        'services.github.app.private_key_path' => $this->keyPath,
        'services.ovh.application_key' => 'ovh-key',
        'services.ovh.application_secret' => 'ovh-secret',
        'services.ovh.consumer_key' => 'ovh-consumer',
        'demos.domain' => 'example.com',
    ]);

    $this->admin = User::factory()->administrator()->create(['first_name' => 'Alice', 'last_name' => 'Admin']);
    $this->demoServer = Server::factory()->create(['name' => 'vps-demo', 'host' => 'demo.example.com', 'ssh_host_key' => 'ssh-ed25519 AAAAdemo']);
    $this->production = Server::factory()->create(['name' => 'vps-prod', 'host' => 'prod.example.com', 'hosts_production' => true, 'ssh_host_key' => 'ssh-ed25519 AAAAprod']);
    $this->staging = Server::factory()->create(['name' => 'vps-staging', 'host' => 'staging.example.com', 'hosts_staging' => true, 'ssh_host_key' => 'ssh-ed25519 AAAAstaging']);
    $this->demo = Demo::factory()->ready()->create(['client_name' => 'Atelier Martin', 'slug' => 'atelier-martin', 'server_id' => $this->demoServer->id, 'user_id' => $this->admin->id]);
});

afterEach(function (): void {
    MockClient::destroyGlobal();
    @unlink($this->keyPath);
});

/**
 * GitHub for a client repository: absent at first ($repositoryExists false)
 * then created, no variable, rule or policy yet unless given.
 *
 * @param  array<class-string, mixed>  $responses  replaces some answers
 */
function fakeCreationGitHub(bool $repositoryExists = false, array $responses = []): MockClient
{
    $keyPair = sodium_crypto_box_keypair();

    return MockClient::global([
        GetRepository::class => MockResponse::make($repositoryExists ? ['name' => 'suitecrm-client-atelier-martin'] : ['message' => 'Not Found'], $repositoryExists ? 200 : 404),
        CreateRepositoryFromTemplate::class => MockResponse::make(['name' => 'suitecrm-client-atelier-martin'], 201),
        UpdateRepository::class => MockResponse::make([]),
        ListRulesets::class => MockResponse::make([]),
        SaveRuleset::class => MockResponse::make(['id' => 1]),
        GetUser::class => MockResponse::make(['id' => 4242, 'login' => 'reviewer']),
        PutEnvironment::class => MockResponse::make([]),
        ListDeploymentBranchPolicies::class => MockResponse::make(['branch_policies' => []]),
        CreateDeploymentBranchPolicy::class => MockResponse::make(['id' => 9]),
        DeleteDeploymentBranchPolicy::class => MockResponse::make([], 204),
        GetEnvironmentVariable::class => MockResponse::make(['message' => 'Not Found'], 404),
        SaveEnvironmentVariable::class => MockResponse::make([], 201),
        GetRepositoryVariable::class => MockResponse::make(['message' => 'Not Found'], 404),
        CreateRepositoryVariable::class => MockResponse::make([], 201),
        GetRepositoryPublicKey::class => MockResponse::make(['key_id' => 'k1', 'key' => base64_encode(sodium_crypto_box_publickey($keyPair))]),
        PutRepositorySecret::class => MockResponse::make([], 201),
        ListInstallationRepositories::class => MockResponse::make(['total_count' => 0, 'repositories' => []]),
        // The step key next (lot 6): its run launched, then waited for.
        GetRepositorySecret::class => MockResponse::make(['message' => 'Not Found'], 404),
        DispatchWorkflow::class => MockResponse::make(['workflow_run_id' => 555, 'html_url' => 'https://github.com/example/suitecrm-core/actions/runs/555']),
        ...$responses,
    ]);
}

function startedClient(): Client
{
    return Client::factory()->create([
        'demo_id' => test()->demo->id,
        'production_server_id' => test()->production->id,
        'staging_server_id' => test()->staging->id,
        'user_id' => test()->admin->id,
    ]);
}

function runSteps(Client $client): void
{
    app()->call([new PrepareClient($client), 'handle']);
}

/**
 * Every request of a class sent, in order: its URL and its body.
 *
 * @param  class-string  $class
 * @return list<array{url: string, body: array<string, mixed>}>
 */
function sentRequests(MockClient $gitHub, string $class): array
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

describe('the form', function (): void {
    it('needs clients.create and a ready demo', function (): void {
        $seller = User::factory()->withPermissions(PermissionName::ViewAllDemos, PermissionName::ViewClients)->create();

        $this->actingAs($seller)->get(route('clients.create', $this->demo))->assertForbidden();
        $this->actingAs($seller)->post(route('clients.store', $this->demo), [])->assertForbidden();

        $failed = Demo::factory()->failed()->create(['user_id' => $this->admin->id, 'server_id' => $this->demoServer->id]);
        $this->actingAs($this->admin)->get(route('clients.create', $failed))->assertForbidden();

        $this->actingAs($this->admin)->get(route('demos.show', $this->demo))
            ->assertInertia(fn (Assert $page) => $page->where('demo.can.promote', true));
    });

    it('offers the servers by role, the silent ones shown but not chosen', function (): void {
        Server::factory()->create(['name' => 'vps-silent', 'hosts_production' => true, 'reachable' => false]);

        $this->actingAs($this->admin)->get(route('clients.create', $this->demo))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Clients/Create')
                ->where('demo.client_name', 'Atelier Martin')
                ->has('productionServers', 2)
                ->where('productionServers.0.name', 'vps-prod')
                ->where('productionServers.1.unreachable', true)
                ->has('stagingServers', 1));
    });

    it('starts the client and follows it on its page', function (): void {
        Queue::fake();
        fakeCreationGitHub();

        $this->actingAs($this->admin)
            ->post(route('clients.store', $this->demo), ['name' => 'Atelier Martin', 'production_server_id' => $this->production->id, 'staging_server_id' => $this->staging->id])
            ->assertRedirect(route('clients.show', 'atelier-martin'));

        $client = Client::query()->sole();
        expect($client->repository)->toBe('suitecrm-client-atelier-martin')
            ->and($client->step)->toBe(ClientStep::Repository)
            ->and($client->demo_id)->toBe($this->demo->id)
            ->and($client->user_id)->toBe($this->admin->id);
        Queue::assertPushed(PrepareClient::class, fn (PrepareClient $job): bool => $job->client->is($client));

        $this->actingAs($this->admin)->get(route('clients.show', 'atelier-martin'))
            ->assertInertia(fn (Assert $page) => $page
                ->component('Clients/Creation')
                ->where('client.step', 'repository')
                ->where('client.working', true)
                ->where('client.launched_by', 'Alice Admin')
                ->has('client.steps', 6));
    });

    it('refuses a repository that already exists', function (): void {
        Queue::fake();
        fakeCreationGitHub(repositoryExists: true);

        $this->actingAs($this->admin)
            ->post(route('clients.store', $this->demo), ['name' => 'Atelier Martin', 'production_server_id' => $this->production->id, 'staging_server_id' => $this->staging->id])
            ->assertSessionHasErrors(['name' => __('clients.creation.errors.exists', ['repository' => 'suitecrm-client-atelier-martin'])]);

        expect(Client::query()->count())->toBe(0);
        Queue::assertNothingPushed();
    });

    it('takes up a client still in creation, its repository already there', function (): void {
        Queue::fake();
        fakeCreationGitHub(repositoryExists: true);
        $client = startedClient();
        $client->markFailed(ClientStep::Settings, 'GitHub a répondu 500');

        $this->actingAs($this->admin)
            ->post(route('clients.store', $this->demo), ['name' => 'Atelier Martin', 'production_server_id' => $this->production->id, 'staging_server_id' => $this->staging->id])
            ->assertSessionHasNoErrors();

        expect(Client::query()->count())->toBe(1);
        Queue::assertPushed(PrepareClient::class, 1);
    });

    it('refuses a production server that does not answer', function (): void {
        Queue::fake();
        fakeCreationGitHub();
        $this->production->forceFill(['reachable' => false])->save();

        $this->actingAs($this->admin)
            ->post(route('clients.store', $this->demo), ['name' => 'Atelier Martin', 'production_server_id' => $this->production->id, 'staging_server_id' => $this->staging->id])
            ->assertSessionHasErrors(['production_server_id' => __('clients.creation.errors.unreachable')]);

        expect(Client::query()->count())->toBe(0);
    });

    it('refuses servers without the role', function (): void {
        Queue::fake();
        fakeCreationGitHub();

        $this->actingAs($this->admin)
            ->post(route('clients.store', $this->demo), ['name' => 'Atelier Martin', 'production_server_id' => $this->staging->id, 'staging_server_id' => $this->production->id])
            ->assertSessionHasErrors(['production_server_id', 'staging_server_id']);
    });
});

describe('the steps', function (): void {
    it('creates the repository from the template, then sets it', function (): void {
        $gitHub = fakeCreationGitHub();
        $client = startedClient();

        runSteps($client);

        $client->refresh();
        expect($client->step)->toBe(ClientStep::Key)
            ->and($client->stepStatus(ClientStep::Repository))->toBe(ClientStepStatus::Done)
            ->and($client->stepStatus(ClientStep::Settings))->toBe(ClientStepStatus::Done)
            ->and($client->failure)->toBeNull();

        $gitHub->assertSent(fn (CreateRepositoryFromTemplate $request): bool => str_ends_with($request->resolveEndpoint(), '/repos/example/suitecrm-client-template/generate')
            && $request->body()->all() === ['owner' => 'example', 'name' => 'suitecrm-client-atelier-martin', 'description' => 'SuiteCRM de Atelier Martin', 'private' => false, 'include_all_branches' => false]);

        // Squash only, the rules of main and of the tags.
        $gitHub->assertSent(fn (UpdateRepository $request): bool => $request->body()->all()['allow_merge_commit'] === false);
        $gitHub->assertSentCount(2, SaveRuleset::class);
        $gitHub->assertSent(fn (SaveRuleset $request): bool => $request->getMethod() === Method::POST && $request->body()->all()['name'] === 'main');

        // production: the reviewer, tags v* and main; support: main only.
        $gitHub->assertSent(fn (PutEnvironment $request): bool => str_ends_with($request->resolveEndpoint(), '/environments/production')
            && $request->body()->all()['reviewers'] === [['type' => 'User', 'id' => 4242]]);
        $gitHub->assertSent(fn (CreateDeploymentBranchPolicy $request): bool => str_contains($request->resolveEndpoint(), '/environments/production/')
            && $request->body()->all() === ['name' => 'v*', 'type' => 'tag']);
        $gitHub->assertSent(fn (CreateDeploymentBranchPolicy $request): bool => str_contains($request->resolveEndpoint(), '/environments/production/')
            && $request->body()->all() === ['name' => 'main', 'type' => 'branch']);
        $gitHub->assertSent(fn (CreateDeploymentBranchPolicy $request): bool => str_contains($request->resolveEndpoint(), '/environments/support/')
            && $request->body()->all() === ['name' => 'main', 'type' => 'branch']);

        $environmentVariables = [];
        foreach (sentRequests($gitHub, SaveEnvironmentVariable::class) as $sent) {
            preg_match('#/environments/([a-z]+)/#', $sent['url'], $matches);
            $environmentVariables[$matches[1]][$sent['body']['name']] = $sent['body']['value'];
        }
        expect($environmentVariables['production'])->toBe(['APP_SLUG' => 'atelier-martin', 'APP_HOST' => 'atelier-martin.example.com', 'DEPLOY_HOST' => 'prod.example.com'])
            ->and($environmentVariables['staging'])->toBe(['APP_SLUG' => 'staging-atelier-martin', 'APP_HOST' => 'staging-atelier-martin.example.com', 'DEPLOY_HOST' => 'staging.example.com'])
            ->and($environmentVariables['support'])->toBe($environmentVariables['production']);

        $variables = array_column(array_column(sentRequests($gitHub, CreateRepositoryVariable::class), 'body'), 'value', 'name');
        expect($variables)->toMatchArray([
            'DEPLOY_USER' => 'deploy',
            'DEPLOY_KNOWN_HOSTS' => "prod.example.com ssh-ed25519 AAAAprod\nstaging.example.com ssh-ed25519 AAAAstaging\ndemo.example.com ssh-ed25519 AAAAdemo",
            'DEMO_DEPLOY_HOST' => 'demo.example.com',
            'SUITE_MANAGER_APP_CLIENT_ID' => 'Iv23-test-client-id',
        ]);

        $secrets = array_map(fn (array $sent): string => basename($sent['url']), sentRequests($gitHub, PutRepositorySecret::class));
        // DEPLOY_SSH_KEY waits for « Autoriser une clé » (the step key goes on, its run queued).
        expect($secrets)->toBe(['SUITE_MANAGER_APP_PRIVATE_KEY', 'OVH_APPLICATION_KEY', 'OVH_APPLICATION_SECRET', 'OVH_CONSUMER_KEY']);
    });

    it('knows the servers that could take the production over', function (): void {
        fakeCreationGitHub(repositoryExists: true);
        Server::factory()->create(['name' => 'vps-standby', 'host' => 'standby.example.com', 'hosts_production' => true, 'ssh_host_key' => 'ssh-ed25519 AAAAstandby']);
        Server::factory()->create(['host' => 'demos-only.example.com', 'hosts_production' => false]);
        $gitHub = MockClient::getGlobal();

        runSteps(startedClient());

        $variables = array_column(array_column(sentRequests($gitHub, CreateRepositoryVariable::class), 'body'), 'value', 'name');
        expect($variables['DEPLOY_KNOWN_HOSTS'])->toBe("prod.example.com ssh-ed25519 AAAAprod\nstaging.example.com ssh-ed25519 AAAAstaging\nstandby.example.com ssh-ed25519 AAAAstandby\ndemo.example.com ssh-ed25519 AAAAdemo");
    });

    it('stops with what to do when the OVH key is missing, then goes on without redoing the repository', function (): void {
        config(['services.ovh.consumer_key' => '']);
        $gitHub = fakeCreationGitHub();
        $client = startedClient();

        runSteps($client);

        $client->refresh();
        expect($client->step)->toBe(ClientStep::Settings)
            ->and($client->hasFailed())->toBeTrue()
            ->and($client->failure)->toBe(__('clients.creation.errors.ovh', ['keys' => 'OVH_CONSUMER_KEY']));
        $gitHub->assertSentCount(1, CreateRepositoryFromTemplate::class);
        // Nothing written before the missing value was seen.
        $gitHub->assertNotSent(UpdateRepository::class);

        // The key is added; « Relancer ». The repository now exists.
        config(['services.ovh.consumer_key' => 'ovh-consumer']);
        MockClient::destroyGlobal();
        $gitHub = fakeCreationGitHub(repositoryExists: true);

        $this->actingAs($this->admin)->post(route('clients.retry', $client))->assertRedirect(route('clients.show', 'atelier-martin'));

        $client->refresh();
        expect($client->step)->toBe(ClientStep::Key)
            ->and($client->failure)->toBeNull();
        $gitHub->assertNotSent(CreateRepositoryFromTemplate::class);
    });

    it('sets again what is already set, to the same end', function (): void {
        $gitHub = fakeCreationGitHub(repositoryExists: true, responses: [
            ListRulesets::class => MockResponse::make([['id' => 11, 'name' => 'main'], ['id' => 12, 'name' => 'tags']]),
            ListDeploymentBranchPolicies::class => fn (PendingRequest $request): MockResponse => MockResponse::make(['branch_policies' => str_contains($request->getUrl(), '/production/')
                ? [['id' => 21, 'name' => 'v*', 'type' => 'tag'], ['id' => 22, 'name' => 'release/*', 'type' => 'branch'], ['id' => 23, 'name' => 'main', 'type' => 'branch']]
                : [['id' => 31, 'name' => 'main', 'type' => 'branch']]]),
            GetEnvironmentVariable::class => MockResponse::make(['name' => 'X', 'value' => 'old']),
        ]);
        $client = startedClient();
        $client->markDone(ClientStep::Repository);

        runSteps($client);

        expect($client->refresh()->step)->toBe(ClientStep::Key);
        $gitHub->assertSent(fn (SaveRuleset $request): bool => $request->getMethod() === Method::PUT && str_ends_with($request->resolveEndpoint(), '/rulesets/11'));
        $gitHub->assertNotSent(fn (SaveRuleset $request): bool => $request->getMethod() === Method::POST);
        // The checks main requires, as in suitecrm-client-template.
        $gitHub->assertSent(fn (SaveRuleset $request): bool => data_get($request->body()->all(), 'rules.3.parameters.required_status_checks.*.context')
            === ['checks / commit-msg', 'checks / quality', 'regression / regression']);
        $gitHub->assertNotSent(CreateDeploymentBranchPolicy::class);
        // Only what is not wanted goes: production's release/*.
        $gitHub->assertSentCount(1, DeleteDeploymentBranchPolicy::class);
        $gitHub->assertSent(fn (DeleteDeploymentBranchPolicy $request): bool => str_ends_with($request->resolveEndpoint(), '/production/deployment-branch-policies/22'));
        $gitHub->assertSent(fn (SaveEnvironmentVariable $request): bool => $request->getMethod() === Method::PATCH);
    });

    it('records a GitHub failure and leaves the queue to try again', function (): void {
        fakeCreationGitHub(responses: [CreateRepositoryFromTemplate::class => MockResponse::make(['message' => 'Server Error'], 500)]);
        $client = startedClient();

        expect(fn () => runSteps($client))->toThrow(RequestException::class);

        $client->refresh();
        expect($client->step)->toBe(ClientStep::Repository)
            ->and($client->hasFailed())->toBeTrue()
            ->and($client->failure)->toContain('500');
    });

    it('relaunches only a failed step, with the permission', function (): void {
        Queue::fake();
        $client = startedClient();

        $this->actingAs($this->admin)->post(route('clients.retry', $client));
        Queue::assertNothingPushed();

        $client->markFailed(ClientStep::Repository, 'GitHub a répondu 500');
        $viewer = User::factory()->withPermissions(PermissionName::ViewClients)->create();
        $this->actingAs($viewer)->post(route('clients.retry', $client))->assertForbidden();

        $this->actingAs($this->admin)->post(route('clients.retry', $client));
        Queue::assertPushed(PrepareClient::class, 1);
    });
});

it('lists a client in creation with its step', function (): void {
    fakeCreationGitHub();
    $client = startedClient();
    $client->markDone(ClientStep::Repository);

    $this->actingAs($this->admin)
        ->getJson(route('clients.data', ['draw' => 1, 'start' => 0, 'length' => 10]))
        ->assertOk()
        ->assertJsonPath('recordsTotal', 1)
        ->assertJsonPath('data.0.repository', 'suitecrm-client-atelier-martin')
        ->assertJsonPath('data.0.server.name', 'vps-prod')
        ->assertJsonPath('data.0.creation.step', 'settings');
});
