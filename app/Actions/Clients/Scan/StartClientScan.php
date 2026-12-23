<?php

namespace App\Actions\Clients\Scan;

use App\Actions\GitHub\LaunchWorkflow;
use App\Enums\ClientScanStatus;
use App\Exceptions\ClientScanRefused;
use App\Http\Integrations\GitHub\Data\Repository;
use App\Jobs\FollowClientScan;
use App\Models\ClientRetirement;
use App\Models\ClientScan;
use App\Models\User;
use App\Support\Clients\ClientState;
use Illuminate\Contracts\Cache\LockProvider;
use Illuminate\Contracts\Cache\Repository as Cache;
use Throwable;

/**
 * Scans the image a client's production runs: scan.yml of its repository,
 * from main, with the version deployed (not the latest release), then
 * followed in the background. It only reads an image: a deployment or a move
 * under way does not refuse it, nor the other way round.
 */
final class StartClientScan
{
    public const string WORKFLOW = 'scan.yml';

    /**
     * Seconds the launch keeps its lock: one request to GitHub.
     */
    private const int LOCK_SECONDS = 60;

    /**
     * What scan.yml accepts; a branch deployed by hand has no image of its own.
     */
    private const string VERSION = '/^v?\d+\.\d+\.\d+$/';

    public function __construct(
        private readonly LaunchWorkflow $launchWorkflow,
        private readonly CloseAbandonedScans $closeAbandoned,
        private readonly PruneClientScans $prune,
        private readonly Cache $cache,
    ) {}

    /**
     * @param  User|null  $user  who asked for it; null: the scheduler
     *
     * @throws ClientScanRefused
     */
    public function handle(ClientState $client, ?User $user = null): ClientScan
    {
        $refusal = self::refusal($client);

        if ($refusal !== null) {
            throw new ClientScanRefused($refusal);
        }

        $store = $this->cache->getStore();
        $lock = $store instanceof LockProvider ? $store->lock("client-scan.{$client->repository}", self::LOCK_SECONDS) : null;

        if ($lock !== null && ! $lock->get()) {
            throw new ClientScanRefused(__('clients.scans.errors.busy'));
        }

        try {
            $this->closeAbandoned->handle();

            if (ClientScan::query()->where('repository', $client->repository)->running()->exists()) {
                throw new ClientScanRefused(__('clients.scans.errors.busy'));
            }

            $version = (string) $client->deployedVersion;
            $scan = ClientScan::query()->create([
                'repository' => $client->repository,
                'version' => $version,
                'user_id' => $user?->id,
                'status' => ClientScanStatus::Running,
            ]);

            try {
                $run = $this->launchWorkflow->handle(Repository::ofPlatform($client->repository), self::WORKFLOW, 'main', ['version' => $version]);
            } catch (Throwable $exception) {
                // Never launched: the scheduler tries again at its next pass.
                $scan->delete();

                throw $exception;
            }

            $scan->update(['run_id' => $run->id, 'run_url' => $run->htmlUrl]);
        } finally {
            $lock?->release();
        }

        $this->prune->handle($client->repository);
        FollowClientScan::dispatch($scan);

        return $scan;
    }

    /**
     * Why this client cannot be scanned, whatever scan already runs; null when
     * it can.
     */
    public static function refusal(ClientState $client): ?string
    {
        if ($client->deployedVersion === null) {
            return __('clients.scans.errors.never_deployed');
        }

        if (preg_match(self::VERSION, $client->deployedVersion) !== 1) {
            return __('clients.scans.errors.not_a_version', ['version' => $client->deployedVersion]);
        }

        if (ClientRetirement::query()->where('repository', $client->repository)->unfinished()->exists()) {
            return __('clients.scans.errors.retiring');
        }

        return null;
    }
}
