<?php

use App\Actions\Clients\Move\StartClientMove;
use App\Enums\ClientRetirementState;
use App\Enums\ClientRetirementStep;
use App\Enums\ClientRunStatus;
use App\Enums\ClientStep;
use App\Enums\PermissionName;
use App\Enums\RoleName;
use App\Http\Integrations\GitHub\Auth\GitHubCredentials;
use App\Http\Integrations\GitHub\Requests\DeleteRepository;
use App\Http\Integrations\GitHub\Requests\DeleteUserPackage;
use App\Http\Integrations\GitHub\Requests\DispatchWorkflow;
use App\Http\Integrations\GitHub\Requests\GetEnvironmentVariable;
use App\Http\Integrations\GitHub\Requests\GetRepository;
use App\Http\Integrations\GitHub\Requests\GetRepositoryVariable;
use App\Http\Integrations\GitHub\Requests\GetUserPackage;
use App\Http\Integrations\GitHub\Requests\GetWorkflowRun;
use App\Http\Integrations\GitHub\Requests\ListDeployments;
use App\Http\Integrations\GitHub\Requests\ListInstallationRepositories;
use App\Http\Integrations\GitHub\Requests\UpdateRepository;
use App\Http\Resources\ClientRetirementResource;
use App\Jobs\RetireClient;
use App\Models\Client;
use App\Models\ClientMove;
use App\Models\ClientRetirement;
use App\Models\ClientRun;
use App\Models\ClientSnapshot;
use App\Models\Demo;
use App\Models\Server;
use App\Models\User;
use Illuminate\Support\Facades\Queue;
use Inertia\Testing\AssertableInertia as Assert;
use Saloon\Http\Faking\MockClient;
use Saloon\Http\Faking\MockResponse;
use Saloon\Http\PendingRequest;
use Saloon\Http\Request;
use Tests\Fakes\FakeGitHubCredentials;

/*
 * « Retirer le client »: the button (administrators), the slug typed again,
 * then RetireClient's steps in order, each one taken up again without
 * redoing what is done. GitHub is MockClient only: nothing is ever retired.
 */

beforeEach(function (): void {
    $this->app->instance(GitHubCredentials::class, new FakeGitHubCredentials);
    config(['services.github.owner' => 'example']);
    $this->admin = User::factory()->administrator()->create(['first_name' => 'Alice', 'last_name' => 'Admin']);

    $this->production = Server::factory()->create(['name' => 'vps-ovh', 'host' => 'vps-ovh.example.com', 'hosts_production' => true, 'ssh_host_key' => 'ssh-ed25519 AAAAovh']);
    $this->staging = Server::factory()->create(['name' => 'vps-pre', 'host' => 'vps-pre.example.com', 'hosts_staging' => true, 'ssh_host_key' => 'ssh-ed25519 AAAApre']);

    // A client made before the suite-manager: a snapshot, no row in clients.
    ClientSnapshot::factory()->create([
        'repository' => 'suitecrm-client-acme',
        'html_url' => 'https://github.com/example/suitecrm-client-acme',
        'deploy_host' => 'vps-ovh.example.com',
        'staging_deploy_host' => 'vps-pre.example.com',
    ]);

    // What GitHub answers, changed by the tests.
    $this->gitHub = (object) [
        'runs' => [],
        'nextRun' => 900,
        'repository' => true,
        'deployments' => true,
        'image' => 200,
        'package' => 403,
    ];
    $state = $this->gitHub;

    $this->mock = MockClient::global([
        GetRepository::class => fn (): MockResponse => $state->repository
            ? MockResponse::make(['name' => 'suitecrm-client-acme'])
            : MockResponse::make(['message' => 'Not Found'], 404),
        GetRepositoryVariable::class => MockResponse::make(['name' => 'DEPLOY_KNOWN_HOSTS', 'value' => '']),
        ListDeployments::class => fn (): MockResponse => MockResponse::make($state->deployments
            ? [['id' => 1, 'ref' => 'v1.0.0', 'created_at' => '2026-12-01T09:00:00Z']]
            : []),
        GetEnvironmentVariable::class => MockResponse::make(['name' => 'APP_SLUG', 'value' => 'acme']),
        DispatchWorkflow::class => function () use ($state): MockResponse {
            $id = $state->nextRun++;
            $state->runs[$id] = 'queued';

            return MockResponse::make(['workflow_run_id' => $id, 'html_url' => "https://github.com/example/runs/{$id}"]);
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
                'html_url' => "https://github.com/example/runs/{$id}", 'created_at' => '2026-12-24T09:00:00Z',
            ]);
        },
        GetUserPackage::class => fn (): MockResponse => MockResponse::make($state->image === 200 ? ['name' => 'suitecrm-client-acme'] : ['message' => 'Package not found.'], $state->image),
        DeleteUserPackage::class => fn (): MockResponse => MockResponse::make($state->package === 204 ? [] : ['message' => 'Resource not accessible by integration'], $state->package),
        DeleteRepository::class => MockResponse::make([], 204),
        UpdateRepository::class => MockResponse::make(['archived' => true]),
        // The list of clients reads GitHub once, the first time.
        ListInstallationRepositories::class => MockResponse::make(['total_count' => 0, 'repositories' => []]),
    ]);
});

afterEach(function (): void {
    MockClient::destroyGlobal();
});

function retireAcme(array $attributes = []): ClientRetirement
{
    return ClientRetirement::factory()->create(['user_id' => test()->admin->id, ...$attributes]);
}

function runRetirement(ClientRetirement $retirement): ClientRetirement
{
    app()->call([new RetireClient($retirement), 'handle']);

    return $retirement->refresh();
}

/**
 * The requests that change something, in order: dispatches (with their
 * workflow and inputs), deletions and archiving.
 *
 * @return list<string|array{0: string, 1: array<string, mixed>}>
 */
function retirementCalls(MockClient $gitHub): array
{
    $calls = [];

    foreach ($gitHub->getRecordedResponses() as $response) {
        $pending = $response->getPendingRequest();
        $request = $pending->getRequest();

        if ($request instanceof DispatchWorkflow) {
            preg_match('#/repos/[^/]+/([^/]+)/actions/workflows/([a-z.-]+)/dispatches$#', $pending->getUrl(), $matches);
            $calls[] = [($matches[1] ?? '').'/'.($matches[2] ?? ''), (array) ($pending->body()?->all()['inputs'] ?? [])];
        } elseif ($request instanceof DeleteUserPackage || $request instanceof DeleteRepository || $request instanceof UpdateRepository) {
            $calls[] = class_basename($request);
        }
    }

    return $calls;
}

describe('the button', function (): void {
    it('is for the administrators only, with what it removes', function (): void {
        $this->actingAs($this->admin)->get(route('clients.show', 'acme'))->assertInertia(fn (Assert $page) => $page
            ->where('can.retire', true)
            ->where('retirementId', null)
            ->where('retireTargets.slug', 'acme')
            ->where('retireTargets.repository', 'example/suitecrm-client-acme')
            ->where('retireTargets.image', 'ghcr.io/example/suitecrm-client-acme')
            ->where('retireTargets.production', 'vps-ovh')
            ->where('retireTargets.staging', 'vps-pre')
            ->where('retireTargets.key_servers', ['vps-ovh', 'vps-pre']));

        $support = User::factory()->withRole(RoleName::Support)->create();
        expect($support->hasPermission(PermissionName::RetireClients))->toBeFalse();

        $this->actingAs($support)->get(route('clients.show', 'acme'))->assertInertia(fn (Assert $page) => $page
            ->where('can.retire', false)
            ->where('retireTargets', null));
        $this->actingAs($support)->post(route('clients.retire.store', 'acme'), ['confirm' => 'acme', 'forget_backups' => true, 'delete_repository' => true])
            ->assertForbidden();
        expect(ClientRetirement::query()->count())->toBe(0);
    });

    it('starts only with the slug typed again', function (): void {
        Queue::fake();

        $this->actingAs($this->admin)->post(route('clients.retire.store', 'acme'), ['confirm' => 'acm', 'forget_backups' => true, 'delete_repository' => true])
            ->assertSessionHasErrors('confirm');
        expect(ClientRetirement::query()->count())->toBe(0);

        $this->actingAs($this->admin)->post(route('clients.retire.store', 'acme'), ['confirm' => 'acme', 'forget_backups' => false, 'delete_repository' => false])
            ->assertRedirect(route('clients.retirements.show', ClientRetirement::query()->sole()));

        $retirement = ClientRetirement::query()->sole();
        expect($retirement->only(['repository', 'slug', 'forget_backups', 'delete_repository', 'user_id']))->toBe([
            'repository' => 'suitecrm-client-acme', 'slug' => 'acme', 'forget_backups' => false, 'delete_repository' => false, 'user_id' => $this->admin->id,
        ])->and($retirement->step)->toBe(ClientRetirementStep::Servers);
        Queue::assertPushed(RetireClient::class);
    });

    it('allows one thing at a time on the client', function (): void {
        Queue::fake();
        retireAcme(['state' => ClientRetirementState::Failed, 'retryable' => true]);

        expect(StartClientMove::isBusy('suitecrm-client-acme'))->toBeTrue();
        $this->actingAs($this->admin)->get(route('clients.show', 'acme'))->assertInertia(fn (Assert $page) => $page->whereNot('retirementId', null));
        $this->actingAs($this->admin)->post(route('clients.retire.store', 'acme'), ['confirm' => 'acme', 'forget_backups' => true, 'delete_repository' => true]);

        expect(ClientRetirement::query()->count())->toBe(1);
        Queue::assertNothingPushed();
    });

    it('retires a creation that stopped, never one at work', function (): void {
        Queue::fake();
        $creation = Client::factory()->create(['name' => 'Essai App', 'slug' => 'essai-app', 'repository' => 'suitecrm-client-essai-app', 'step' => ClientStep::Init]);

        $this->actingAs($this->admin)->post(route('clients.retire.store', 'essai-app'), ['confirm' => 'essai-app', 'forget_backups' => true, 'delete_repository' => true]);
        expect(ClientRetirement::query()->count())->toBe(0);

        $creation->update(['steps' => [ClientStep::Init->value => ['status' => 'failed', 'started_at' => null, 'completed_at' => null]]]);
        $this->actingAs($this->admin)->get(route('clients.show', 'essai-app'))->assertInertia(fn (Assert $page) => $page
            ->component('Clients/Creation')
            ->where('canRetire', true)
            ->where('retireTargets.repository', 'example/suitecrm-client-essai-app'));
        $this->actingAs($this->admin)->post(route('clients.retire.store', 'essai-app'), ['confirm' => 'essai-app', 'forget_backups' => true, 'delete_repository' => true]);

        expect(ClientRetirement::query()->sole()->only(['repository', 'name']))->toBe(['repository' => 'suitecrm-client-essai-app', 'name' => 'Essai App']);
    });
});

describe('the steps', function (): void {
    it('runs them in order, waiting for the approvals, then keeps a trace', function (): void {
        $demo = Demo::factory()->ready()->create();
        Client::factory()->create(['slug' => 'acme', 'repository' => 'suitecrm-client-acme', 'step' => ClientStep::Done, 'demo_id' => $demo->id]);
        ClientRun::factory()->create(['repository' => 'suitecrm-client-acme']);
        ClientMove::factory()->create(['repository' => 'suitecrm-client-acme']);
        $retirement = retireAcme();

        // « Retirer le client », waiting for the approval of the production.
        $this->gitHub->runs = [];
        runRetirement($retirement);
        $this->gitHub->runs[900] = 'waiting';
        $retirement = runRetirement($retirement);
        expect($retirement->step)->toBe(ClientRetirementStep::Servers)
            ->and(collect((new ClientRetirementResource($retirement))->resolve()['steps'])->firstWhere('step', 'servers')['status'])->toBe('waiting');

        // Then the key, waiting for David.
        $this->gitHub->runs[900] = 'success';
        $retirement = runRetirement($retirement);
        expect($retirement->step)->toBe(ClientRetirementStep::Key)->and($retirement->servers_outcome)->toBe('done');

        $this->gitHub->runs[901] = 'success';
        $retirement = runRetirement($retirement);

        expect($retirement->state)->toBe(ClientRetirementState::Done)
            ->and($retirement->image_outcome)->toBe(ClientRetirement::IMAGE_MANUAL)
            ->and($retirement->repository_outcome)->toBe(ClientRetirement::REPOSITORY_DELETED)
            ->and(retirementCalls($this->mock))->toMatchArray([
                ['suitecrm-client-acme/retire.yml', ['confirm' => 'acme', 'forget_backups' => 'true']],
                2 => 'DeleteUserPackage',
                3 => 'DeleteRepository',
            ]);

        // The key leaves every recorded server, those of the demo's factory too.
        [$workflow, $inputs] = retirementCalls($this->mock)[1];
        expect($workflow)->toBe('suitecrm-core/authorize-key.yml')
            ->and($inputs['mode'])->toBe('revoke')
            ->and($inputs['repository'])->toBe('suitecrm-client-acme')
            ->and(explode("\n", $inputs['servers']))->toContain('vps-ovh.example.com ssh-ed25519 AAAAovh', 'vps-pre.example.com ssh-ed25519 AAAApre');

        // Its rows are gone, the demo and the trace stay.
        expect(Client::query()->count())->toBe(0)
            ->and(ClientSnapshot::query()->count())->toBe(0)
            ->and(ClientRun::query()->count())->toBe(0)
            ->and(ClientMove::query()->count())->toBe(0)
            ->and($demo->fresh())->not->toBeNull()
            ->and(ClientRetirement::query()->sole()->isDone())->toBeTrue();

        $this->actingAs($this->admin)->get(route('clients.retirements.show', $retirement))
            ->assertRedirect(route('clients.index'))
            ->assertSessionHas('inertia.flash_data.success', 'Le client Acme est retiré.');
        $this->actingAs($this->admin)->get(route('clients.index'))->assertInertia(fn (Assert $page) => $page
            ->where('retirements.0.name', 'Acme')
            ->where('retirements.0.launched_by', 'Alice Admin')
            ->where('retirements.0.manual.0.key', 'image')
            ->where('retirements.0.manual.0.url', 'https://github.com/users/example/packages/container/suitecrm-client-acme/settings'));
    });

    it('keeps the backups and archives the repository when asked', function (): void {
        $retirement = retireAcme(['forget_backups' => false, 'delete_repository' => false]);
        runRetirement($retirement);
        $this->gitHub->runs[900] = 'success';
        runRetirement($retirement);
        $this->gitHub->runs[901] = 'success';
        $this->gitHub->package = 204;
        $retirement = runRetirement($retirement);

        expect($retirement->repository_outcome)->toBe(ClientRetirement::REPOSITORY_ARCHIVED)
            ->and($retirement->image_outcome)->toBe(ClientRetirement::IMAGE_DELETED)
            ->and($retirement->manualSteps())->toBe([])
            ->and(retirementCalls($this->mock)[0][1]['forget_backups'])->toBe('false')
            ->and(array_slice(retirementCalls($this->mock), 2))->toBe(['DeleteUserPackage', 'UpdateRepository']);
        $this->mock->assertSent(fn (Request $request): bool => $request instanceof UpdateRepository && $request->body()->all() === ['archived' => true]);
    });

    it('takes a stopped step up again without redoing what is done', function (): void {
        $retirement = retireAcme();
        runRetirement($retirement);
        $this->gitHub->runs[900] = 'failure';
        $retirement = runRetirement($retirement);

        expect($retirement->state)->toBe(ClientRetirementState::Failed)
            ->and($retirement->canRetry())->toBeTrue()
            ->and($retirement->failure)->toContain('Retirer le client');

        // « Relancer »: the failed run is launched again.
        Queue::fake();
        $this->actingAs($this->admin)->post(route('clients.retirements.retry', $retirement))->assertRedirect(route('clients.retirements.show', $retirement));
        Queue::assertPushed(RetireClient::class);
        $retirement = runRetirement($retirement->refresh());
        $this->gitHub->runs[901] = 'success';
        $retirement = runRetirement($retirement);

        // The key fails: « Relancer » never launches « Retirer le client » again.
        $this->gitHub->runs[902] = 'failure';
        $retirement = runRetirement($retirement);
        expect($retirement->step)->toBe(ClientRetirementStep::Key)->and($retirement->state)->toBe(ClientRetirementState::Failed);

        $retirement->restart();
        runRetirement($retirement);
        $this->gitHub->runs[903] = 'success';
        $retirement = runRetirement($retirement);

        $workflows = array_map(fn (array $call): string => $call[0], array_filter(retirementCalls($this->mock), 'is_array'));
        expect($retirement->isDone())->toBeTrue()
            ->and(array_values($workflows))->toBe([
                'suitecrm-client-acme/retire.yml',
                'suitecrm-client-acme/retire.yml',
                'suitecrm-core/authorize-key.yml',
                'suitecrm-core/authorize-key.yml',
            ]);
    });

    it('passes the servers of a client never deployed', function (): void {
        $this->gitHub->deployments = false;
        $retirement = runRetirement(retireAcme());

        expect($retirement->servers_outcome)->toBe(ClientRetirement::SERVERS_NOTHING)
            ->and($retirement->step)->toBe(ClientRetirementStep::Key)
            ->and(retirementCalls($this->mock)[0][0])->toBe('suitecrm-core/authorize-key.yml');
    });

    it('links to the very run that waits for an approval', function (): void {
        $retirement = runRetirement(retireAcme());
        $approvalUrls = fn (): array => array_column((new ClientRetirementResource($retirement->refresh()))->resolve()['steps'], 'approval_url', 'step');

        // Launched, not waiting yet: nothing to approve.
        expect(array_filter($approvalUrls()))->toBe([]);

        $this->gitHub->runs[900] = 'waiting';
        runRetirement($retirement);
        expect(array_filter($approvalUrls()))->toBe(['servers' => 'https://github.com/example/runs/900']);

        $this->gitHub->runs[900] = 'success';
        runRetirement($retirement);
        $this->gitHub->runs[901] = 'waiting';
        runRetirement($retirement);
        expect(array_filter($approvalUrls()))->toBe(['key' => 'https://github.com/example/runs/901']);
    });

    it('gives no approval link while the address of the run is unknown', function (?string $url): void {
        $retirement = retireAcme(['step' => ClientRetirementStep::Key, 'run_id' => 901, 'run_url' => $url, 'run_status' => ClientRunStatus::Waiting]);

        $this->actingAs($this->admin)->get(route('clients.retirements.show', $retirement))->assertInertia(fn (Assert $page) => $page
            ->where('retirement.steps.1.status', 'waiting')
            ->where('retirement.steps.1.approval_url', null));
    })->with(['none' => null, 'empty' => '']);

    it('has nothing to delete when the client never published an image', function (): void {
        $this->gitHub->image = 404;
        $retirement = runRetirement(retireAcme(['step' => ClientRetirementStep::Image]));

        expect($retirement->isDone())->toBeTrue()
            ->and($retirement->image_outcome)->toBe(ClientRetirement::IMAGE_NOTHING)
            ->and($retirement->manualSteps())->toBe([])
            ->and(collect((new ClientRetirementResource($retirement))->resolve()['steps'])->firstWhere('step', 'image')['status'])->toBe('skipped')
            ->and(retirementCalls($this->mock))->toBe(['DeleteRepository']);
    });

    it('leaves the image by hand when GitHub refuses to delete it, or to say whether it exists', function (int $image, int $deletion): void {
        $this->gitHub->image = $image;
        $this->gitHub->package = $deletion;
        $retirement = runRetirement(retireAcme(['step' => ClientRetirementStep::Image]));

        expect($retirement->image_outcome)->toBe(ClientRetirement::IMAGE_MANUAL)
            ->and($retirement->manualSteps())->toBe(['image'])
            ->and(collect((new ClientRetirementResource($retirement))->resolve()['steps'])->firstWhere('step', 'image')['status'])->toBe('manual');
    })->with(['deletion forbidden' => [200, 403], 'deletion hidden' => [200, 404], 'reading forbidden' => [403, 403]]);

    it('says the servers are left to do by hand when the repository is gone', function (): void {
        $this->gitHub->repository = false;
        $retirement = runRetirement(retireAcme());

        expect($retirement->servers_outcome)->toBe(ClientRetirement::SERVERS_MANUAL)
            ->and($retirement->manualSteps())->toBe(['servers']);

        $this->actingAs($this->admin)->get(route('clients.retirements.show', $retirement))->assertInertia(fn (Assert $page) => $page
            ->component('Clients/Retirement')
            ->where('retirement.steps.0.status', 'manual')
            ->where('retirement.manual.0.key', 'servers'));
    });
});

describe('« Abandonner »', function (): void {
    it('gives up a retirement stopped before anything was removed', function (): void {
        $retirement = retireAcme();
        $retirement->markFailed('no workflow', retryable: true);

        $this->actingAs($this->admin)->get(route('clients.retirements.show', $retirement))
            ->assertInertia(fn (Assert $page) => $page->where('retirement.can_abandon', true));
        $this->post(route('clients.retirements.abandon', $retirement))
            ->assertRedirect(route('clients.show', 'acme'))
            ->assertInertiaFlash('success', __('clients.retire.flash.abandoned'));

        expect($retirement->refresh()->state)->toBe(ClientRetirementState::Abandoned)
            ->and(StartClientMove::isBusy('suitecrm-client-acme'))->toBeFalse()
            ->and(retirementCalls($this->mock))->toBe([]);

        $this->get(route('clients.show', 'acme'))->assertInertia(fn (Assert $page) => $page->where('retirementId', null));
        $this->get(route('clients.retirements.show', $retirement))->assertRedirect(route('clients.show', 'acme'));
        $this->get(route('clients.index'))->assertInertia(fn (Assert $page) => $page->where('retirements.0.state', 'abandoned'));
    });

    it('is refused once « Retirer le client » was launched, even after « Relancer »', function (): void {
        $retirement = runRetirement(retireAcme());
        $this->gitHub->runs[900] = 'failure';
        $retirement = runRetirement($retirement);
        expect($retirement->canAbandon())->toBeFalse();

        // « Relancer » forgets the failed run, then stops before a new one.
        $retirement->restart();
        $retirement->markFailed('GitHub', retryable: true);
        expect($retirement->run_id)->toBeNull();

        $this->actingAs($this->admin)->post(route('clients.retirements.abandon', $retirement))
            ->assertInertiaFlash('error', __('clients.retire.flash.not_abandonable'));
        expect($retirement->refresh()->state)->toBe(ClientRetirementState::Failed);
    });

    it('is for the administrators only', function (): void {
        $retirement = retireAcme();
        $retirement->markFailed('stopped', retryable: true);

        $this->actingAs(User::factory()->withRole(RoleName::Support)->create())->post(route('clients.retirements.abandon', $retirement))->assertForbidden();
        expect($retirement->refresh()->state)->toBe(ClientRetirementState::Failed);
    });
});
