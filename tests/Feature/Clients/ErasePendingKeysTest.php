<?php

use App\Enums\ClientMoveState;
use App\Enums\ClientRunStatus;
use App\Http\Integrations\GitHub\Auth\GitHubCredentials;
use App\Http\Integrations\GitHub\Requests\DispatchWorkflow;
use App\Http\Integrations\GitHub\Requests\GetRepositoryVariable;
use App\Jobs\MoveClient;
use App\Models\Client;
use App\Models\ClientMove;
use App\Models\Server;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Log;
use Saloon\Http\Faking\MockClient;
use Saloon\Http\Faking\MockResponse;
use Tests\Fakes\FakeGitHubCredentials;

/*
 * clients:erase-pending-keys, every night: the private keys left waiting for
 * more than 7 days by a creation or a move never taken up again.
 */

afterEach(function (): void {
    MockClient::destroyGlobal();
});

it('erases the keys untouched for more than 7 days, with a line in the log', function (): void {
    Log::spy();
    $failed = ['state' => ClientMoveState::Failed, 'pending_deploy_key' => 'waiting', 'run_id' => 500, 'run_url' => 'https://github.com/example/runs/500', 'run_status' => ClientRunStatus::Failure];

    $this->travel(-8)->days();
    $oldMove = ClientMove::factory()->create($failed);
    $oldClient = Client::factory()->create(['pending_deploy_key' => 'waiting']);
    $this->travelBack();
    $this->travel(-6)->days();
    $recentMove = ClientMove::factory()->create($failed);
    $this->travelBack();

    $this->artisan('clients:erase-pending-keys')
        ->expectsOutputToContain(__('clients.pending_keys.summary', ['count' => 2, 'days' => 7]))
        ->assertSuccessful();

    expect($oldMove->refresh()->pending_deploy_key)->toBeNull()
        ->and($oldMove->run_id)->toBeNull()
        ->and($oldMove->state)->toBe(ClientMoveState::Failed)
        ->and($oldClient->refresh()->pending_deploy_key)->toBeNull()
        ->and($recentMove->refresh()->pending_deploy_key)->toBe('waiting');

    Log::shouldHaveReceived('info')->twice()->withArgs(
        fn (string $message, array $context): bool => $message === 'Pending deploy key erased' && ! in_array('waiting', $context, true),
    );
});

it('lets « Relancer » make a new pair once the key is erased', function (): void {
    $this->app->instance(GitHubCredentials::class, new FakeGitHubCredentials);
    $server = Server::factory()->create(['host' => 'new.example.com', 'ssh_host_key' => 'ssh-ed25519 AAAAnew']);
    $gitHub = MockClient::global([
        GetRepositoryVariable::class => MockResponse::make(['name' => 'DEPLOY_KNOWN_HOSTS', 'value' => 'old.example.com ssh-ed25519 AAAAold']),
        DispatchWorkflow::class => MockResponse::make(['workflow_run_id' => 501, 'html_url' => 'https://github.com/example/runs/501']),
    ]);

    $this->travel(-8)->days();
    $move = ClientMove::factory()->create([
        'production_server_id' => $server->id, 'state' => ClientMoveState::Failed, 'retryable' => true,
        'deploy_public_key' => 'ssh-ed25519 AAAAerased', 'pending_deploy_key' => 'waiting', 'run_id' => 500, 'run_status' => ClientRunStatus::Success,
    ]);
    $this->travelBack();
    $this->artisan('clients:erase-pending-keys')->assertSuccessful();

    $move->refresh()->restart();
    app()->call([new MoveClient($move), 'handle']);

    expect($move->refresh()->pending_deploy_key)->toContain('PRIVATE KEY')
        ->and($move->deploy_public_key)->not->toBe('ssh-ed25519 AAAAerased');
    $gitHub->assertSent(fn (DispatchWorkflow $request): bool => $request->body()->all()['inputs']['public_key'] === $move->deploy_public_key);
});

it('runs every night', function (): void {
    $events = array_values(array_filter(
        app(Schedule::class)->events(),
        fn (Event $event): bool => str_contains((string) $event->command, 'clients:erase-pending-keys'),
    ));

    expect($events)->toHaveCount(1)
        ->and($events[0]->expression)->toBe('37 3 * * *')
        ->and($events[0]->environments)->toBe([]);
});
