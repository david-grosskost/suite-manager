<?php

use App\Actions\Clients\Move\StartClientMove;
use App\Enums\ClientAction;
use App\Enums\ClientMoveState;
use App\Enums\ClientMoveStep;
use App\Enums\ClientRunStatus;
use App\Enums\PermissionName;
use App\Enums\RoleName;
use App\Http\Integrations\GitHub\Auth\GitHubCredentials;
use App\Http\Integrations\GitHub\Requests\CreateRepositoryVariable;
use App\Http\Integrations\GitHub\Requests\DispatchWorkflow;
use App\Http\Integrations\GitHub\Requests\GetEnvironmentVariable;
use App\Http\Integrations\GitHub\Requests\GetRepositoryPublicKey;
use App\Http\Integrations\GitHub\Requests\GetRepositoryVariable;
use App\Http\Integrations\GitHub\Requests\GetWorkflowRun;
use App\Http\Integrations\GitHub\Requests\ListRunJobs;
use App\Http\Integrations\GitHub\Requests\PutRepositorySecret;
use App\Http\Integrations\GitHub\Requests\SaveEnvironmentVariable;
use App\Http\Integrations\GitHub\Requests\UpdateRepositoryVariable;
use App\Http\Resources\ClientMoveResource;
use App\Jobs\MoveClient;
use App\Models\Client;
use App\Models\ClientMove;
use App\Models\ClientRun;
use App\Models\ClientSnapshot;
use App\Models\Server;
use App\Models\User;
use Illuminate\Support\Facades\Queue;
use Inertia\Testing\AssertableInertia as Assert;
use Saloon\Http\Faking\MockClient;
use Saloon\Http\Faking\MockResponse;
use Saloon\Http\PendingRequest;
use Tests\Fakes\FakeGitHubCredentials;

/*
 * « Modifier l'emplacement sur les serveurs »: the popup and its refusals,
 * then MoveClient, step by step: the key on the new servers (« Autoriser une
 * clé » of the core), their host keys in DEPLOY_KNOWN_HOSTS, « Déménager » of
 * the production then of the staging, and DEPLOY_HOST written only once the
 * workflow succeeded. GitHub is a MockClient whose answers each test sets in
 * $this->gitHub (state read at each request).
 */

beforeEach(function (): void {
    $this->app->instance(GitHubCredentials::class, new FakeGitHubCredentials);
    config(['services.github.owner' => 'example']);
    $this->admin = User::factory()->administrator()->create(['first_name' => 'Alice', 'last_name' => 'Admin']);

    $this->standby = Server::factory()->create(['name' => 'vps-secours', 'host' => 'standby.example.com', 'hosts_production' => true]);
    $this->oldProduction = Server::factory()->create(['name' => 'vps-ovh', 'host' => 'old.example.com', 'hosts_production' => true, 'ssh_host_key' => 'ssh-ed25519 AAAAold']);
    $this->newProduction = Server::factory()->create([
        'name' => 'vps-hostinger', 'host' => 'new.example.com', 'hosts_production' => true,
        'ssh_host_key' => 'ssh-ed25519 AAAAnew', 'standby_server_id' => $this->standby->id,
    ]);
    $this->silent = Server::factory()->unreachable()->create(['name' => 'vps-silent', 'hosts_production' => true]);
    $this->oldStaging = Server::factory()->create(['name' => 'vps-pre-a', 'host' => 'old-staging.example.com', 'hosts_staging' => true]);
    $this->newStaging = Server::factory()->create(['name' => 'vps-pre-b', 'host' => 'new-staging.example.com', 'hosts_staging' => true, 'ssh_host_key' => 'ssh-ed25519 AAAAnewstaging']);

    ClientSnapshot::factory()->create([
        'repository' => 'suitecrm-client-acme',
        'html_url' => 'https://github.com/example/suitecrm-client-acme',
        'deploy_host' => 'old.example.com',
        'staging_deploy_host' => 'old-staging.example.com',
    ]);

    // What GitHub answers, changed by the tests.
    $this->gitHub = (object) [
        'knownHosts' => "old.example.com ssh-ed25519 AAAAold\nold-staging.example.com ssh-ed25519 AAAAoldstaging",
        'runs' => [],
        'jobs' => [],
        'nextRun' => 500,
        'deployHosts' => [],
    ];
    $state = $this->gitHub;

    $this->mock = MockClient::global([
        GetRepositoryVariable::class => fn (): MockResponse => MockResponse::make(['name' => 'DEPLOY_KNOWN_HOSTS', 'value' => $state->knownHosts]),
        UpdateRepositoryVariable::class => function (PendingRequest $request) use ($state): MockResponse {
            $state->knownHosts = (string) $request->body()?->all()['value'];

            return MockResponse::make([], 204);
        },
        CreateRepositoryVariable::class => MockResponse::make([], 201),
        GetRepositoryPublicKey::class => MockResponse::make(['key_id' => 'k1', 'key' => base64_encode(sodium_crypto_box_publickey(sodium_crypto_box_keypair()))]),
        PutRepositorySecret::class => MockResponse::make([], 201),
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
                'html_url' => "https://github.com/example/runs/{$id}", 'created_at' => '2026-12-22T09:00:00Z',
            ]);
        },
        ListRunJobs::class => fn (): MockResponse => MockResponse::make(['total_count' => count($state->jobs), 'jobs' => $state->jobs]),
        GetEnvironmentVariable::class => function (PendingRequest $request) use ($state): MockResponse {
            $parts = explode('/', $request->getUrl());
            $environment = $parts[count($parts) - 3];
            $name = end($parts);

            return match (true) {
                $name === 'APP_SLUG' => MockResponse::make(['name' => 'APP_SLUG', 'value' => $environment === 'staging' ? 'staging-acme' : 'acme']),
                isset($state->deployHosts[$environment]) => MockResponse::make(['name' => $name, 'value' => $state->deployHosts[$environment]]),
                default => MockResponse::make(['message' => 'Not Found'], 404),
            };
        },
        SaveEnvironmentVariable::class => function (PendingRequest $request) use ($state): MockResponse {
            $parts = explode('/', $request->getUrl());
            $environment = $parts[array_search('environments', $parts, true) + 1];
            $state->deployHosts[$environment] = (string) $request->body()?->all()['value'];

            return MockResponse::make([], 201);
        },
    ]);
});

afterEach(function (): void {
    MockClient::destroyGlobal();
});

function moveAcme(?Server $production, ?Server $staging = null): ClientMove
{
    return ClientMove::factory()->create([
        'user_id' => test()->admin->id,
        'production_server_id' => $production?->id,
        'staging_server_id' => $staging?->id,
        'old_production_host' => 'old.example.com',
        'old_staging_host' => 'old-staging.example.com',
        'production_slug' => null,
    ]);
}

/**
 * The message shown when a pending key had to stay.
 */
function keyKept(string $why, ?int $status = null, string $message = ''): string
{
    return __('clients.move.flash.key_kept', ['reason' => __("clients.pending_keys.{$why}", [
        'reason' => __('repositories.errors.github', ['status' => $status, 'message' => $message]),
    ])]);
}

function runMove(ClientMove $move): ClientMove
{
    app()->call([new MoveClient($move), 'handle']);

    return $move->refresh();
}

/**
 * The dispatches sent, in order: [workflow file, inputs].
 *
 * @return list<array{0: string, 1: array<string, mixed>}>
 */
function moveDispatches(MockClient $gitHub): array
{
    $sent = [];

    foreach ($gitHub->getRecordedResponses() as $response) {
        $pending = $response->getPendingRequest();

        if ($pending->getRequest() instanceof DispatchWorkflow) {
            preg_match('#/workflows/([a-z.-]+)/dispatches$#', $pending->getUrl(), $matches);
            $sent[] = [$matches[1] ?? '', (array) ($pending->body()?->all()['inputs'] ?? [])];
        }
    }

    return $sent;
}

/**
 * The job « production » of a failed run of move.yml, its steps up to the
 * one that failed, then the others skipped.
 *
 * @param  list<string>  $ran  steps that ran, the last one failed
 * @return list<array<string, mixed>>
 */
function failedMoveJob(string $environment, array $ran, array $others = []): array
{
    $steps = [];
    $number = 1;

    foreach ($ran as $index => $name) {
        $steps[] = ['number' => $number++, 'name' => $name, 'status' => 'completed', 'conclusion' => $index === count($ran) - 1 ? 'failure' : 'success'];
    }

    foreach ($others as $name => $conclusion) {
        $steps[] = ['number' => $number++, 'name' => $name, 'status' => 'completed', 'conclusion' => $conclusion];
    }

    return [['id' => 1, 'name' => "move / {$environment}", 'status' => 'completed', 'conclusion' => 'failure', 'steps' => $steps]];
}

describe('the popup', function (): void {
    it('offers the production servers that answer, the staging servers and the standby server', function (): void {
        $this->actingAs($this->admin)
            ->get(route('clients.show', 'acme'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('can.move', true)
                ->where('moveOptions.slug', 'acme')
                ->where('moveOptions.production', [
                    ['id' => $this->newProduction->id, 'name' => 'vps-hostinger', 'standby' => 'vps-secours'],
                    ['id' => $this->oldProduction->id, 'name' => 'vps-ovh', 'standby' => null],
                    ['id' => $this->standby->id, 'name' => 'vps-secours', 'standby' => null],
                ])
                ->where('moveOptions.staging', [
                    ['id' => $this->oldStaging->id, 'name' => 'vps-pre-a'],
                    ['id' => $this->newStaging->id, 'name' => 'vps-pre-b'],
                ])
                ->where('moveOptions.current.production_id', $this->oldProduction->id)
                ->where('moveOptions.current.staging_id', $this->oldStaging->id)
                ->where('move', null));
    });

    it('offers no staging server to a client without a staging', function (): void {
        ClientSnapshot::query()->update(['staging_deploy_host' => null]);

        $this->actingAs($this->admin)
            ->get(route('clients.show', 'acme'))
            ->assertInertia(fn (Assert $page) => $page->where('moveOptions.staging', null));
    });

    it('starts the move and its job', function (): void {
        Queue::fake();

        $this->actingAs($this->admin)
            ->post(route('clients.move.store', 'acme'), [
                'production_server_id' => $this->newProduction->id,
                'staging_server_id' => $this->newStaging->id,
                'confirm' => 'acme',
            ])
            ->assertRedirect(route('clients.show', 'acme'));

        $move = ClientMove::query()->sole();
        expect($move->production_server_id)->toBe($this->newProduction->id)
            ->and($move->staging_server_id)->toBe($this->newStaging->id)
            ->and($move->old_production_host)->toBe('old.example.com')
            ->and($move->old_staging_host)->toBe('old-staging.example.com')
            ->and($move->step)->toBe(ClientMoveStep::Key)
            ->and($move->state)->toBe(ClientMoveState::Running);
        Queue::assertPushed(MoveClient::class);
    });

    it('moves the staging alone without typing the slug', function (): void {
        Queue::fake();

        $this->actingAs($this->admin)
            ->post(route('clients.move.store', 'acme'), [
                'production_server_id' => $this->oldProduction->id,
                'staging_server_id' => $this->newStaging->id,
            ])
            ->assertRedirect(route('clients.show', 'acme'));

        expect(ClientMove::query()->sole()->production_server_id)->toBeNull();
    });
});

describe('refusals', function (): void {
    it('needs the permission clients.move', function (): void {
        Queue::fake();
        $viewer = User::factory()->withPermissions(PermissionName::ViewClients)->create();

        $this->actingAs($viewer)
            ->get(route('clients.show', 'acme'))
            ->assertInertia(fn (Assert $page) => $page->where('can.move', false)->where('moveOptions', null));
        $this->actingAs($viewer)
            ->post(route('clients.move.store', 'acme'), ['production_server_id' => $this->newProduction->id, 'confirm' => 'acme'])
            ->assertForbidden();
        $this->actingAs($viewer)->post(route('clients.move.retry', moveAcme($this->newProduction)))->assertForbidden();

        expect(ClientMove::query()->count())->toBe(1);
        Queue::assertNothingPushed();
    });

    it('refuses a wrong slug when the production moves', function (): void {
        Queue::fake();

        $this->actingAs($this->admin)
            ->post(route('clients.move.store', 'acme'), ['production_server_id' => $this->newProduction->id, 'confirm' => 'acm'])
            ->assertSessionHasErrors(['confirm' => __('clients.move.errors.confirm', ['slug' => 'acme'])]);

        expect(ClientMove::query()->count())->toBe(0);
        Queue::assertNothingPushed();
    });

    it('refuses nothing to move, a silent server, a staging the client does not have', function (): void {
        Queue::fake();
        $this->actingAs($this->admin);

        $this->post(route('clients.move.store', 'acme'), ['production_server_id' => $this->oldProduction->id, 'staging_server_id' => $this->oldStaging->id])
            ->assertSessionHasErrors(['production_server_id' => __('clients.move.errors.same')]);
        $this->post(route('clients.move.store', 'acme'), ['production_server_id' => $this->silent->id, 'confirm' => 'acme'])
            ->assertSessionHasErrors(['production_server_id' => __('clients.move.errors.unreachable', ['server' => 'vps-silent'])]);

        ClientSnapshot::query()->update(['staging_deploy_host' => null]);
        $this->post(route('clients.move.store', 'acme'), ['production_server_id' => $this->oldProduction->id, 'staging_server_id' => $this->newStaging->id])
            ->assertSessionHasErrors(['staging_server_id' => __('clients.move.errors.no_staging')]);

        expect(ClientMove::query()->count())->toBe(0);
    });

    it('refuses a move while an action runs on the client, and the actions while a move runs', function (): void {
        Queue::fake();
        ClientRun::factory()->create(['repository' => 'suitecrm-client-acme']);

        $this->actingAs($this->admin)
            ->post(route('clients.move.store', 'acme'), ['production_server_id' => $this->newProduction->id, 'confirm' => 'acme'])
            ->assertSessionHas('inertia.flash_data.error', __('clients.move.errors.busy'));
        expect(ClientMove::query()->count())->toBe(0);

        ClientRun::query()->delete();
        moveAcme($this->newProduction);

        $this->post(route('clients.staging.store', 'acme'), ['refresh' => false])
            ->assertSessionHasErrors(['environment' => __('clients.errors.busy')]);
    });
});

describe('the steps', function (): void {
    it('authorizes the key, adds the host key, moves the production, then writes DEPLOY_HOST', function (): void {
        Client::factory()->create(['repository' => 'suitecrm-client-acme', 'slug' => 'acme', 'deploy_public_key' => 'ssh-ed25519 AAAAclient']);
        $move = moveAcme($this->newProduction);

        // 1. « Autoriser une clé » of the core, for the new server only.
        $move = runMove($move);
        expect($move->step)->toBe(ClientMoveStep::Key)
            ->and(moveDispatches($this->mock))->toBe([['authorize-key.yml', [
                'mode' => 'authorize',
                'repository' => 'suitecrm-client-acme',
                'public_key' => 'ssh-ed25519 AAAAclient',
                'servers' => 'new.example.com ssh-ed25519 AAAAnew',
            ]]]);

        $this->gitHub->runs[500] = 'waiting';
        $move = runMove($move);
        expect($move->run_status)->toBe(ClientRunStatus::Waiting)
            ->and($this->gitHub->deployHosts)->toBe([]);

        // 2. and 3. Approved: the host key, then « Déménager » of the production.
        $this->gitHub->runs[500] = 'success';
        $move = runMove($move);
        expect($move->step)->toBe(ClientMoveStep::Production)
            ->and($this->gitHub->knownHosts)->toContain('new.example.com ssh-ed25519 AAAAnew')
            ->and($this->gitHub->knownHosts)->toContain('old.example.com ssh-ed25519 AAAAold')
            ->and(moveDispatches($this->mock)[1])->toBe(['move.yml', [
                'environment' => 'production',
                'confirm' => 'acme',
                'server_host' => 'new.example.com',
                'server_host_key' => 'ssh-ed25519 AAAAnew',
            ]])
            ->and($move->production_slug)->toBe('acme')
            ->and($this->gitHub->deployHosts)->toBe([]);

        $run = ClientRun::query()->sole();
        expect($run->action)->toBe(ClientAction::Move)->and($run->ref)->toBe('main')->and($run->run_id)->toBe(501);

        // Still at work: DEPLOY_HOST untouched.
        $this->gitHub->runs[501] = 'in_progress';
        $move = runMove($move);
        expect($this->gitHub->deployHosts)->toBe([])->and($move->production_moved_at)->toBeNull();

        // 4. Done: DEPLOY_HOST, then the staging step passes (it stays).
        $this->gitHub->runs[501] = 'success';
        $move = runMove($move);
        expect($this->gitHub->deployHosts)->toBe(['production' => 'new.example.com'])
            ->and($move->state)->toBe(ClientMoveState::Done)
            ->and($move->production_moved_at)->not->toBeNull()
            ->and($run->refresh()->status)->toBe(ClientRunStatus::Success)
            ->and(count(moveDispatches($this->mock)))->toBe(2);
    });

    it('skips the key when the new servers are already known, and moves the production before the staging', function (): void {
        $this->gitHub->knownHosts .= "\nnew.example.com ssh-ed25519 AAAAnew\nnew-staging.example.com ssh-ed25519 AAAAnewstaging";
        $move = moveAcme($this->newProduction, $this->newStaging);

        $move = runMove($move);
        expect($move->step)->toBe(ClientMoveStep::Production)
            ->and(moveDispatches($this->mock))->toHaveCount(1)
            ->and(moveDispatches($this->mock)[0][1]['environment'])->toBe('production');

        $this->gitHub->runs[500] = 'success';
        $move = runMove($move);
        expect($move->step)->toBe(ClientMoveStep::Staging)
            ->and($this->gitHub->deployHosts)->toBe(['production' => 'new.example.com'])
            ->and(moveDispatches($this->mock)[1][1])->toMatchArray(['environment' => 'staging', 'confirm' => 'staging-acme', 'server_host' => 'new-staging.example.com']);

        $this->gitHub->runs[501] = 'success';
        $move = runMove($move);
        expect($move->state)->toBe(ClientMoveState::Done)
            ->and($this->gitHub->deployHosts)->toBe(['production' => 'new.example.com', 'staging' => 'new-staging.example.com']);
    });

    it('makes a new key for a client made by hand, authorized on all its servers before it is used', function (): void {
        $move = runMove(moveAcme($this->newProduction));

        // Until the approval: the old key stays in DEPLOY_SSH_KEY, the new one waits encrypted.
        $this->mock->assertNotSent(PutRepositorySecret::class);
        expect($move->pending_deploy_key)->toContain('PRIVATE KEY');
        $inputs = moveDispatches($this->mock)[0][1];
        expect($inputs['public_key'])->toStartWith('ssh-ed25519 ')
            ->and($inputs['public_key'])->toBe($move->deploy_public_key)
            ->and(explode("\n", $inputs['servers']))->toBe([
                'old.example.com ssh-ed25519 AAAAold',
                'old-staging.example.com ssh-ed25519 AAAAoldstaging',
                'new.example.com ssh-ed25519 AAAAnew',
            ]);

        // « Relancer » after a refused approval: the same key, no new secret.
        $this->gitHub->runs[500] = 'failure';
        $move = runMove($move);
        expect($move->state)->toBe(ClientMoveState::Failed)->and($move->canRetry())->toBeTrue();

        $this->actingAs($this->admin)->post(route('clients.move.retry', $move));
        $move = runMove($move->refresh());

        $this->mock->assertNotSent(PutRepositorySecret::class);
        expect(moveDispatches($this->mock)[1][1]['public_key'])->toBe($move->deploy_public_key);

        // Approved: the secret is written once, the private key erased, then the host key.
        $this->gitHub->runs[501] = 'success';
        $move = runMove($move);

        $this->mock->assertSentCount(1, PutRepositorySecret::class);
        expect($move->pending_deploy_key)->toBeNull()
            ->and($move->step)->toBe(ClientMoveStep::Production)
            ->and($this->gitHub->knownHosts)->toContain('new.example.com ssh-ed25519 AAAAnew');
    });
});

describe('failures', function (): void {
    beforeEach(function (): void {
        $this->gitHub->knownHosts .= "\nnew.example.com ssh-ed25519 AAAAnew";
    });

    it('offers « Relancer » when the production failed before the address switched', function (): void {
        $move = runMove(moveAcme($this->newProduction));
        $this->gitHub->runs[500] = 'failure';
        $this->gitHub->jobs = failedMoveJob('production', ['Check the settings', 'Check both servers', 'Cut acme on old.example.com and capture it'], [
            'Point the address to new.example.com' => 'skipped',
            'Put everything back' => 'success',
        ]);

        $move = runMove($move);
        expect($move->state)->toBe(ClientMoveState::Failed)
            ->and($move->canRetry())->toBeTrue()
            ->and($move->failure)->toBe(__('clients.move.errors.run_failed_before.production', ['status' => ClientRunStatus::Failure->label()]))
            ->and($this->gitHub->deployHosts)->toBe([]);

        $this->actingAs($this->admin)
            ->get(route('clients.show', 'acme'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('move.state', 'failed')
                ->where('move.can_retry', true)
                ->where('move.run_url', 'https://github.com/example/runs/500'));

        // « Relancer » launches « Déménager » again.
        Queue::fake();
        $this->post(route('clients.move.retry', $move))->assertRedirect(route('clients.show', 'acme'));
        Queue::assertPushed(MoveClient::class);
        runMove($move->refresh());
        expect(moveDispatches($this->mock))->toHaveCount(2);
    });

    it('leaves to an administrator a production that failed after the address switched', function (): void {
        $move = runMove(moveAcme($this->newProduction));
        $this->gitHub->runs[500] = 'failure';
        $this->gitHub->jobs = failedMoveJob('production', ['Cut acme on old.example.com and capture it', 'Put acme in place on new.example.com', 'Point the address to new.example.com', 'Smoke test by the address'], [
            'Put everything back' => 'skipped',
        ]);

        $move = runMove($move);
        expect($move->state)->toBe(ClientMoveState::Failed)
            ->and($move->canRetry())->toBeFalse()
            ->and($this->gitHub->deployHosts)->toBe([]);

        $this->actingAs($this->admin)
            ->get(route('clients.show', 'acme'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('move.can_retry', false)
                ->where('move.doc_url', fn (string $url): bool => str_contains($url, 'docs/workflows.md')));

        Queue::fake();
        $this->post(route('clients.move.retry', $move))
            ->assertSessionHas('inertia.flash_data.error', __('clients.move.flash.not_retryable'));
        Queue::assertNothingPushed();
    });

    it('leaves to an administrator a cut whose old instance did not start again', function (): void {
        $move = runMove(moveAcme($this->newProduction));
        $this->gitHub->runs[500] = 'failure';
        $this->gitHub->jobs = failedMoveJob('production', ['Cut acme on old.example.com and capture it', 'Put acme in place on new.example.com'], [
            'Point the address to new.example.com' => 'skipped',
            'Put everything back' => 'failure',
        ]);

        expect(runMove($move)->canRetry())->toBeFalse();
    });

    it('offers « Relancer » for a staging not deleted yet, not after', function (): void {
        $this->gitHub->knownHosts .= "\nnew-staging.example.com ssh-ed25519 AAAAnewstaging";
        $move = runMove(moveAcme(null, $this->newStaging));
        $this->gitHub->runs[500] = 'failure';
        $this->gitHub->jobs = failedMoveJob('staging', ['Check the settings', 'Check both servers'], ['Delete staging-acme on old-staging.example.com' => 'skipped']);

        expect(runMove($move)->canRetry())->toBeTrue();

        $move = moveAcme(null, $this->newStaging);
        $move = runMove($move);
        $this->gitHub->runs[$move->run_id] = 'failure';
        $this->gitHub->jobs = failedMoveJob('staging', ['Check both servers', 'Delete staging-acme on old-staging.example.com', 'Deploy 1.0.0 on new-staging.example.com']);

        expect(runMove($move)->canRetry())->toBeFalse();
    });
});

it('reminds what is left to do on the old server after a production moved', function (): void {
    $move = ClientMove::factory()->done()->create([
        'user_id' => $this->admin->id,
        'production_server_id' => $this->newProduction->id,
        'production_slug' => 'acme',
    ]);

    $this->actingAs($this->admin)
        ->get(route('clients.show', 'acme'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('move.cleanup.host', 'old.example.com')
            ->where('move.cleanup.devkit', ClientMoveResource::DEVKIT_VERSION)
            ->where('move.cleanup.commands', [
                'cd /srv/suitecrm/acme && curl -fsSLo server.sh https://raw.githubusercontent.com/david-grosskost/suitecrm-devkit/v'.ClientMoveResource::DEVKIT_VERSION.'/deploy/server.sh && bash server.sh retire acme',
                'cd /srv/server && make standby@forget INSTANCE=acme',
            ]));

    $this->post(route('clients.move.cleaned', $move))->assertRedirect(route('clients.show', 'acme'));

    $this->get(route('clients.show', 'acme'))
        ->assertInertia(fn (Assert $page) => $page->where('move.cleanup', null));
});

describe('« Abandonner »', function (): void {
    it('gives a stopped move up: key erased, client free again, nothing changed in GitHub', function (): void {
        $move = runMove(moveAcme($this->newProduction));
        $this->gitHub->runs[500] = 'failure';
        $move = runMove($move);
        expect($move->pending_deploy_key)->not->toBeNull();

        $this->actingAs($this->admin)->get(route('clients.show', 'acme'))
            ->assertInertia(fn (Assert $page) => $page->where('move.can_abandon', true)->where('move.leftovers', []));

        $this->post(route('clients.move.abandon', $move))
            ->assertRedirect(route('clients.show', 'acme'))
            ->assertInertiaFlash('success', __('clients.move.flash.abandoned'));

        $move->refresh();
        expect($move->state)->toBe(ClientMoveState::Abandoned)
            ->and($move->pending_deploy_key)->toBeNull()
            ->and($move->canRetry())->toBeFalse()
            ->and($move->leftovers())->toBe(['new_key'])
            ->and(StartClientMove::isBusy('suitecrm-client-acme'))->toBeFalse()
            ->and(moveDispatches($this->mock))->toHaveCount(1);
        $this->mock->assertNotSent(PutRepositorySecret::class);

        $this->get(route('clients.show', 'acme'))->assertInertia(fn (Assert $page) => $page
            ->where('move.state', 'abandoned')
            ->where('move.can_retry', false)
            ->where('move.can_abandon', false)
            ->where('move.leftovers', [__('clients.move.leftovers.new_key')]));

        // « Relancer » no longer takes it up.
        Queue::fake();
        $this->post(route('clients.move.retry', $move));
        Queue::assertNothingPushed();
    });

    it('writes a key the servers already accept before erasing it, whatever status was recorded', function (): void {
        $move = runMove(moveAcme($this->newProduction));
        // Stopped while waiting; approved in GitHub since.
        $move->markFailed('lost', retryable: true);
        $this->gitHub->runs[500] = 'success';

        $this->actingAs($this->admin)->post(route('clients.move.abandon', $move))
            ->assertInertiaFlash('success', __('clients.move.flash.abandoned'));

        $this->mock->assertSentCount(1, PutRepositorySecret::class);
        $this->mock->assertSent(fn (PutRepositorySecret $request): bool => str_ends_with($request->resolveEndpoint(), '/suitecrm-client-acme/actions/secrets/DEPLOY_SSH_KEY'));
        expect($move->refresh()->state)->toBe(ClientMoveState::Abandoned)
            ->and($move->pending_deploy_key)->toBeNull()
            ->and($move->leftovers())->toBe(['servers']);
    });

    it('erases nothing and says why when the key cannot be written', function (): void {
        $move = runMove(moveAcme($this->newProduction));
        $move->markFailed('lost', retryable: true);
        $key = $move->pending_deploy_key;
        $this->gitHub->runs[500] = 'success';
        $this->mock->addResponse(MockResponse::make(['message' => 'Resource not accessible'], 403), PutRepositorySecret::class);

        $this->actingAs($this->admin)->post(route('clients.move.abandon', $move))
            ->assertRedirect(route('clients.show', 'acme'))
            ->assertInertiaFlash('error', keyKept('not_written', 403, 'Resource not accessible'));

        expect($move->refresh()->state)->toBe(ClientMoveState::Failed)
            ->and($move->pending_deploy_key)->toBe($key)
            ->and($move->canRetry())->toBeTrue();
    });

    it('erases nothing while the authorization may still succeed, or cannot be read', function (string|int $answer, Closure $flash): void {
        $move = runMove(moveAcme($this->newProduction));
        $move->markFailed('lost', retryable: true);
        is_string($answer)
            ? $this->gitHub->runs[500] = $answer
            : $this->mock->addResponse(MockResponse::make(['message' => 'Down'], $answer), GetWorkflowRun::class);

        $this->actingAs($this->admin)->post(route('clients.move.abandon', $move))
            ->assertInertiaFlash('error', $flash());

        $this->mock->assertNotSent(PutRepositorySecret::class);
        expect($move->refresh()->state)->toBe(ClientMoveState::Failed)
            ->and($move->pending_deploy_key)->toContain('PRIVATE KEY');
    })->with([
        'waiting for its approval' => ['waiting', fn (): string => keyKept('in_progress')],
        'GitHub down' => [500, fn (): string => keyKept('unreadable', 500, 'Down')],
    ]);

    it('never writes over the newer key of a later move', function (): void {
        $move = runMove(moveAcme($this->newProduction));
        $move->markFailed('lost', retryable: true);
        $this->gitHub->runs[500] = 'success';
        moveAcme($this->newProduction)->update(['step' => ClientMoveStep::Production, 'state' => ClientMoveState::Failed, 'deploy_public_key' => 'ssh-ed25519 AAAAnewer']);

        $this->actingAs($this->admin)->post(route('clients.move.abandon', $move));

        $this->mock->assertNotSent(PutRepositorySecret::class);
        expect($move->refresh()->state)->toBe(ClientMoveState::Abandoned)->and($move->pending_deploy_key)->toBeNull();
    });

    it('does not take the run of another step for the authorization of the key', function (): void {
        $move = moveAcme($this->newProduction);
        $move->update(['step' => ClientMoveStep::Production, 'run_id' => 500, 'run_status' => ClientRunStatus::Success, 'pending_deploy_key' => 'refused']);
        $move->markFailed('stopped', retryable: true);
        $this->gitHub->runs[500] = 'success';

        $this->actingAs($this->admin)->post(route('clients.move.abandon', $move));

        $this->mock->assertNotSent(PutRepositorySecret::class);
        expect($move->refresh()->state)->toBe(ClientMoveState::Abandoned)->and($move->pending_deploy_key)->toBeNull();
    });

    it('frees a client whose run was never followed to its end, and says to look at it', function (): void {
        $move = moveAcme($this->newProduction);
        $move->update(['step' => ClientMoveStep::Production, 'run_id' => 500, 'run_status' => ClientRunStatus::Waiting]);
        $run = ClientRun::factory()->create(['repository' => $move->repository, 'action' => ClientAction::Move, 'run_id' => 500, 'status' => ClientRunStatus::Waiting]);
        $move->markFailed('lost', retryable: true);
        expect(StartClientMove::isBusy($move->repository))->toBeTrue();

        $this->actingAs($this->admin)->post(route('clients.move.abandon', $move));

        expect(StartClientMove::isBusy($move->repository))->toBeFalse()
            ->and($run->refresh()->status)->toBe(ClientRunStatus::Lost)
            ->and($move->refresh()->leftovers())->toBe(['run', 'servers']);
    });

    it('says what is left, from the step it stopped on', function (array $attributes, array $expected): void {
        $move = moveAcme($this->newProduction, $this->newStaging);
        $move->update(['state' => ClientMoveState::Abandoned, ...$attributes]);

        expect($move->refresh()->leftovers())->toBe($expected);
    })->with([
        'nothing launched' => [['step' => ClientMoveStep::Key], []],
        'its own key refused' => [['step' => ClientMoveStep::Key, 'run_id' => 1, 'run_status' => ClientRunStatus::Failure], ['servers']],
        'production before the switch' => [['step' => ClientMoveStep::Production, 'run_id' => 1, 'run_status' => ClientRunStatus::Failure, 'retryable' => true], ['servers']],
        'production after the switch' => [['step' => ClientMoveStep::Production, 'run_id' => 1, 'run_status' => ClientRunStatus::Failure], ['servers', 'production']],
        'production moved, DEPLOY_HOST not written' => [['step' => ClientMoveStep::Production, 'run_id' => 1, 'run_status' => ClientRunStatus::Success, 'production_moved_at' => '2026-12-22 10:00:00', 'retryable' => true], ['servers', 'deploy_host_production']],
        'staging deleted' => [['step' => ClientMoveStep::Staging, 'run_id' => 1, 'run_status' => ClientRunStatus::Failure, 'production_moved_at' => '2026-12-22 10:00:00'], ['servers', 'staging']],
        'staging moved, DEPLOY_HOST not written' => [['step' => ClientMoveStep::Staging, 'run_id' => 1, 'run_status' => ClientRunStatus::Success, 'production_moved_at' => '2026-12-22 10:00:00', 'staging_moved_at' => '2026-12-22 11:00:00', 'retryable' => true], ['deploy_host_staging']],
    ]);

    it('is refused for a move at work or over', function (ClientMoveState $state): void {
        $move = moveAcme($this->newProduction);
        $move->update(['state' => $state]);

        $this->actingAs($this->admin)->post(route('clients.move.abandon', $move))
            ->assertInertiaFlash('error', __('clients.move.flash.not_abandonable'));

        expect($move->refresh()->state)->toBe($state);
    })->with([ClientMoveState::Running, ClientMoveState::Done]);

    it('is for the administrators only', function (): void {
        $move = moveAcme($this->newProduction);
        $move->markFailed('stopped', retryable: true);
        $support = User::factory()->withRole(RoleName::Support)->create();

        $this->actingAs($support)->get(route('clients.show', 'acme'))
            ->assertInertia(fn (Assert $page) => $page->where('can.move', true)->where('move.can_abandon', false));
        $this->actingAs($support)->post(route('clients.move.abandon', $move))->assertForbidden();

        expect($move->refresh()->state)->toBe(ClientMoveState::Failed);
    });
});
