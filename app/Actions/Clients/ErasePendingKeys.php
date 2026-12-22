<?php

namespace App\Actions\Clients;

use App\Models\Client;
use App\Models\ClientMove;
use Illuminate\Support\Facades\Log;

/**
 * Erases the private deploy keys still waiting in the database (creations and
 * moves that stopped and were never taken up again), untouched for more than
 * DAYS days. The run they waited for is forgotten with them: « Relancer »
 * then makes a new pair, instead of authorizing a key whose private part is
 * gone.
 */
final class ErasePendingKeys
{
    public const int DAYS = 7;

    /**
     * How many keys were erased; one line in the log for each.
     */
    public function handle(): int
    {
        $limit = now()->subDays(self::DAYS);
        $erased = 0;

        foreach ([Client::class, ClientMove::class] as $model) {
            // Never the key itself: it is not even decrypted.
            $rows = $model::query()->whereNotNull('pending_deploy_key')->where('updated_at', '<', $limit)->get(['id', 'repository', 'run_url']);

            foreach ($rows as $row) {
                $updated = $model::query()->whereKey($row->id)->where('updated_at', '<', $limit)->update([
                    'pending_deploy_key' => null, 'run_id' => null, 'run_url' => null, 'run_status' => null,
                ]);

                if ($updated === 0) {
                    continue;
                }

                $erased++;
                Log::info('Pending deploy key erased', [
                    'repository' => $row->repository,
                    'table' => $row->getTable(),
                    'id' => $row->id,
                    'run' => $row->run_url,
                ]);
            }
        }

        return $erased;
    }
}
