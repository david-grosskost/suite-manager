<?php

use App\Enums\ClientMoveState;
use App\Enums\ClientMoveStep;
use App\Enums\ClientRunStatus;
use App\Enums\ClientStep;
use App\Http\Integrations\GitHub\Auth\GitHubCredentials;
use App\Http\Integrations\GitHub\Requests\DispatchWorkflow;
use App\Http\Integrations\GitHub\Requests\GetRepositoryPublicKey;
use App\Http\Integrations\GitHub\Requests\GetRepositoryVariable;
use App\Http\Integrations\GitHub\Requests\GetWorkflowRun;
use App\Http\Integrations\GitHub\Requests\PutRepositorySecret;
use App\Jobs\MoveClient;
use App\Models\Client;
use App\Models\ClientMove;
use App\Models\Server;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Log;
use Saloon\Http\Faking\MockClient;
use Saloon\Http\Faking\MockResponse;
use Saloon\Http\PendingRequest;
use Tests\Fakes\FakeGitHubCredentials;

/*
 * clients:erase-pending-keys, every night: the private keys left waiting for
 * more than 7 days by a creation or a move never taken up again.
 */

beforeEach(function (): void {
    $this->app->instance(GitHubCredentials::class, new FakeGitHubCredentials);
    config(['services.github.owner' => 'example']);

    // What « Autoriser une clé » became in GitHub: [status, conclusion].
    $this->gitHub = (object) ['run' => ['completed', 'failure']];
    $state = $this->gitHub;

    $this->mock = MockClient::global([
        GetWorkflowRun::class => fn (): MockResponse => MockResponse::make([
            'id' => 500, 'name' => 'run', 'status' => $state->run[0], 'conclusion' => $state->run[1],
            'html_url' => 'https://github.com/example/runs/500', 'created_at' => '2026-12-22T09:00:00Z',
        ]),
        GetRepositoryPublicKey::class => MockResponse::make(['key_id' => 'k1', 'key' => base64_encode(sodium_crypto_box_publickey(sodium_crypto_box_keypair()))]),
        PutRepositorySecret::class => MockResponse::make([], 201),
        GetRepositoryVariable::class => MockResponse::make(['name' => 'DEPLOY_KNOWN_HOSTS', 'value' => 'old.example.com ssh-ed25519 AAAAold']),
        DispatchWorkflow::class => MockResponse::make(['workflow_run_id' => 501, 'html_url' => 'https://github.com/example/runs/501']),
    ]);
});

afterEach(function (): void {
    MockClient::destroyGlobal();
});

/**
 * A move stopped on its key, untouched for some days.
 *
 * @param  array<string, mixed>  $attributes
 */
function stoppedMove(int $days, array $attributes = []): ClientMove
{
    test()->travel(-$days)->days();
    $move = ClientMove::factory()->create([
        'state' => ClientMoveState::Failed, 'retryable' => true, 'deploy_public_key' => 'ssh-ed25519 AAAAwaiting', 'pending_deploy_key' => 'waiting',
        'run_id' => 500, 'run_url' => 'https://github.com/example/runs/500', 'run_status' => ClientRunStatus::Failure, ...$attributes,
    ]);
    test()->travelBack();

    return $move;
}

it('erases the keys untouched for more than 7 days, with a line in the log', function (): void {
    Log::spy();
    $oldMove = stoppedMove(8);
    $recentMove = stoppedMove(6);
    $this->travel(-8)->days();
    $oldClient = Client::factory()->create(['pending_deploy_key' => 'waiting']);
    $this->travelBack();

    $this->artisan('clients:erase-pending-keys')
        ->expectsOutputToContain(__('clients.pending_keys.summary', ['count' => 2, 'days' => 7]))
        ->assertSuccessful();

    $this->mock->assertNotSent(PutRepositorySecret::class);
    expect($oldMove->refresh()->pending_deploy_key)->toBeNull()
        ->and($oldMove->run_id)->toBeNull()
        ->and($oldMove->state)->toBe(ClientMoveState::Failed)
        ->and($oldClient->refresh()->pending_deploy_key)->toBeNull()
        ->and($recentMove->refresh()->pending_deploy_key)->toBe('waiting');

    Log::shouldHaveReceived('info')->twice()->withArgs(
        fn (string $message, array $context): bool => $message === 'Pending deploy key erased' && ! in_array('waiting', $context, true),
    );
});

it('first writes in DEPLOY_SSH_KEY a key the servers already accept', function (): void {
    $this->gitHub->run = ['completed', 'success'];
    $move = stoppedMove(8, ['run_status' => ClientRunStatus::Waiting]);
    $this->travel(-8)->days();
    $client = Client::factory()->create(['step' => ClientStep::Key, 'pending_deploy_key' => 'waiting', 'run_id' => 500, 'run_status' => ClientRunStatus::Waiting]);
    $this->travelBack();

    $this->artisan('clients:erase-pending-keys')->assertSuccessful();

    $this->mock->assertSentCount(2, PutRepositorySecret::class);
    foreach ([$move, $client] as $row) {
        $this->mock->assertSent(fn (PutRepositorySecret $request): bool => str_ends_with($request->resolveEndpoint(), "/{$row->repository}/actions/secrets/DEPLOY_SSH_KEY"));
    }
    // « Relancer » goes on with the key in place.
    expect($move->refresh()->pending_deploy_key)->toBeNull()
        ->and($move->run_id)->toBe(500)
        ->and($move->run_status)->toBe(ClientRunStatus::Success)
        ->and($client->refresh()->pending_deploy_key)->toBeNull()
        ->and($client->key_authorized_at)->not->toBeNull();
});

it('keeps a key it cannot write, says so, and goes on with the others', function (): void {
    Log::spy();
    $this->gitHub->run = ['completed', 'success'];
    $this->mock->addResponse(fn (PendingRequest $request): MockResponse => str_contains($request->getUrl(), 'client-acme/')
        ? MockResponse::make(['message' => 'Resource not accessible'], 403)
        : MockResponse::make([], 201), PutRepositorySecret::class);
    $kept = stoppedMove(8);
    $written = stoppedMove(8, ['repository' => 'suitecrm-client-other']);

    $this->artisan('clients:erase-pending-keys')
        ->expectsOutputToContain('suitecrm-client-acme')
        ->expectsOutputToContain(__('clients.pending_keys.summary', ['count' => 1, 'days' => 7]))
        ->assertSuccessful();

    expect($kept->refresh()->pending_deploy_key)->toBe('waiting')
        ->and($kept->run_id)->toBe(500)
        ->and($written->refresh()->pending_deploy_key)->toBeNull();
    Log::shouldHaveReceived('warning')->once()->withArgs(
        fn (string $message, array $context): bool => $message === 'Pending deploy key kept' && str_contains($context['reason'], '403') && ! in_array('waiting', $context, true),
    );
});

it('keeps a key whose authorization still waits for its approval', function (): void {
    $this->gitHub->run = ['waiting', null];
    $move = stoppedMove(8);

    $this->artisan('clients:erase-pending-keys')->assertSuccessful();

    $this->mock->assertNotSent(PutRepositorySecret::class);
    expect($move->refresh()->pending_deploy_key)->toBe('waiting');
});

it('never forgets the run of another step', function (): void {
    $move = stoppedMove(8, ['step' => ClientMoveStep::Production, 'run_status' => ClientRunStatus::Success]);

    $this->artisan('clients:erase-pending-keys')->assertSuccessful();

    $this->mock->assertNotSent(PutRepositorySecret::class);
    expect($move->refresh()->pending_deploy_key)->toBeNull()->and($move->run_id)->toBe(500);
});

it('lets « Relancer » make a new pair once a refused key is erased', function (): void {
    $server = Server::factory()->create(['host' => 'new.example.com', 'ssh_host_key' => 'ssh-ed25519 AAAAnew']);
    $move = stoppedMove(8, ['production_server_id' => $server->id]);
    $this->artisan('clients:erase-pending-keys')->assertSuccessful();

    $move->refresh()->restart();
    app()->call([new MoveClient($move), 'handle']);

    expect($move->refresh()->pending_deploy_key)->toContain('PRIVATE KEY')
        ->and($move->deploy_public_key)->not->toBe('ssh-ed25519 AAAAwaiting');
    $this->mock->assertSent(fn (DispatchWorkflow $request): bool => $request->body()->all()['inputs']['public_key'] === $move->deploy_public_key);
});

it('runs every night', function (): void {
    $events = array_values(array_filter(
        app(Schedule::class)->events(),
        fn (Event $event): bool => str_contains((string) $event->command, 'clients:erase-pending-keys'),
    ));

    expect($events)->toHaveCount(1)
        ->and($events[0]->expression)->toBe('37 3 * * *')
        ->and($events[0]->environments)->toBe(['production']);
});
