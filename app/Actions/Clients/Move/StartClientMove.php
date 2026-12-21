<?php

namespace App\Actions\Clients\Move;

use App\Enums\ClientMoveState;
use App\Enums\ClientMoveStep;
use App\Exceptions\ClientBusy;
use App\Jobs\MoveClient;
use App\Models\ClientMove;
use App\Models\ClientRetirement;
use App\Models\ClientRun;
use App\Models\Server;
use App\Models\User;
use App\Support\Clients\ClientRow;
use Illuminate\Contracts\Cache\LockProvider;
use Illuminate\Contracts\Cache\Repository as Cache;

/**
 * Starts the move of a client's production, staging or both to other servers
 * (null: it stays), run by MoveClient in the background. Refused while any
 * action, or another move, is at work on the client (ClientBusy): one at a
 * time.
 */
final class StartClientMove
{
    private const int LOCK_SECONDS = 30;

    public function __construct(private readonly Cache $cache) {}

    /**
     * @throws ClientBusy
     */
    public function handle(ClientRow $row, ?Server $production, ?Server $staging, User $user): ClientMove
    {
        $repository = $row->client->repository;
        $store = $this->cache->getStore();
        $lock = $store instanceof LockProvider ? $store->lock("client-run.{$repository}.move", self::LOCK_SECONDS) : null;

        if ($lock !== null && ! $lock->get()) {
            throw new ClientBusy;
        }

        try {
            if (self::isBusy($repository)) {
                throw new ClientBusy;
            }

            $move = ClientMove::query()->create([
                'repository' => $repository,
                'user_id' => $user->id,
                'production_server_id' => $production?->id,
                'staging_server_id' => $staging?->id,
                'old_production_host' => $row->client->deployHost,
                'old_staging_host' => $row->client->stagingDeployHost,
                'step' => ClientMoveStep::Key,
                'state' => ClientMoveState::Running,
            ]);
        } finally {
            $lock?->release();
        }

        MoveClient::dispatch($move);

        return $move;
    }

    /**
     * Whether an action launched here, a move or a retirement (running or
     * stopped on a step) is at work on the client.
     */
    public static function isBusy(string $repository): bool
    {
        return ClientMove::query()->where('repository', $repository)->where('state', ClientMoveState::Running)->exists()
            || ClientRetirement::query()->where('repository', $repository)->unfinished()->exists()
            || ClientRun::query()->where('repository', $repository)->inProgress()->exists();
    }
}
