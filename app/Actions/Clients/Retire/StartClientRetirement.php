<?php

namespace App\Actions\Clients\Retire;

use App\Actions\Clients\Move\StartClientMove;
use App\Enums\ClientRetirementState;
use App\Enums\ClientRetirementStep;
use App\Exceptions\ClientBusy;
use App\Jobs\RetireClient;
use App\Models\ClientRetirement;
use App\Models\User;
use Illuminate\Contracts\Cache\LockProvider;
use Illuminate\Contracts\Cache\Repository as Cache;

/**
 * Starts « Retirer le client », run by RetireClient in the background.
 * Refused while any action, move or retirement is at work on the client
 * (ClientBusy): one at a time.
 */
final class StartClientRetirement
{
    private const int LOCK_SECONDS = 30;

    public function __construct(private readonly Cache $cache) {}

    /**
     * @throws ClientBusy
     */
    public function handle(string $repository, string $slug, string $name, bool $forgetBackups, bool $deleteRepository, User $user): ClientRetirement
    {
        $store = $this->cache->getStore();
        $lock = $store instanceof LockProvider ? $store->lock("client-run.{$repository}.move", self::LOCK_SECONDS) : null;

        if ($lock !== null && ! $lock->get()) {
            throw new ClientBusy;
        }

        try {
            if (StartClientMove::isBusy($repository)) {
                throw new ClientBusy;
            }

            $retirement = ClientRetirement::query()->create([
                'repository' => $repository,
                'slug' => $slug,
                'name' => $name,
                'user_id' => $user->id,
                'forget_backups' => $forgetBackups,
                'delete_repository' => $deleteRepository,
                'step' => ClientRetirementStep::Servers,
                'state' => ClientRetirementState::Running,
            ]);
        } finally {
            $lock?->release();
        }

        RetireClient::dispatch($retirement);

        return $retirement;
    }
}
