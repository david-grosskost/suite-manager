<?php

namespace App\Actions\Clients;

use App\Actions\GitHub\LaunchWorkflow;
use App\Enums\ClientAction;
use App\Enums\ClientMoveState;
use App\Enums\ClientRunStatus;
use App\Exceptions\ClientBusy;
use App\Http\Integrations\GitHub\Data\Repository;
use App\Jobs\FollowClientRun;
use App\Models\ClientMove;
use App\Models\ClientRetirement;
use App\Models\ClientRun;
use App\Models\User;
use App\Support\Clients\ClientState;
use Illuminate\Contracts\Cache\LockProvider;
use Illuminate\Contracts\Cache\Repository as Cache;
use Throwable;

/**
 * Launches a workflow on a client's repository, records the launch and
 * follows the run in the background. Refused while another one runs on the
 * same client and environment (ClientBusy). Inputs are shown in the run's
 * logs: never a secret.
 */
final class StartClientRun
{
    /**
     * Seconds the launch keeps its lock: a few requests to GitHub.
     */
    private const int LOCK_SECONDS = 30;

    public function __construct(
        private readonly LaunchWorkflow $launchWorkflow,
        private readonly Cache $cache,
    ) {}

    /**
     * @param  array<string, string|bool>  $inputs
     *
     * @throws ClientBusy
     */
    public function handle(ClientState $client, ClientAction $action, string $environment, string $ref, array $inputs, User $user): ClientRun
    {
        $store = $this->cache->getStore();
        $lock = $store instanceof LockProvider
            ? $store->lock("client-run.{$client->repository}.{$environment}", self::LOCK_SECONDS)
            : null;

        if ($lock !== null && ! $lock->get()) {
            throw new ClientBusy;
        }

        try {
            if (self::isBusy($client->repository, $environment)) {
                throw new ClientBusy;
            }

            $clientRun = ClientRun::query()->create([
                'repository' => $client->repository,
                'action' => $action,
                'environment' => $environment,
                'ref' => $ref,
                'inputs' => $inputs,
                'user_id' => $user->id,
                'status' => ClientRunStatus::Queued,
            ]);

            try {
                $run = $this->launchWorkflow->handle(Repository::ofPlatform($client->repository), $action->workflow(), $ref, $inputs);
            } catch (Throwable $exception) {
                $clientRun->delete();

                throw $exception;
            }

            $clientRun->update(['run_id' => $run->id, 'run_url' => $run->htmlUrl]);
        } finally {
            $lock?->release();
        }

        FollowClientRun::dispatch($clientRun, $run->id);

        return $clientRun;
    }

    /**
     * Whether a run launched here is still at work on this client and
     * environment, or a move on this client (it changes its servers).
     */
    public static function isBusy(string $repository, string $environment): bool
    {
        return ClientMove::query()->where('repository', $repository)->where('state', ClientMoveState::Running)->exists()
            || ClientRetirement::query()->where('repository', $repository)->unfinished()->exists()
            || ClientRun::query()
                ->where('repository', $repository)
                ->where('environment', $environment)
                ->inProgress()
                ->exists();
    }
}
