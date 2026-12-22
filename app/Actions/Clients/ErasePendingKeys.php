<?php

namespace App\Actions\Clients;

use App\Enums\PendingKeyOutcome;
use App\Exceptions\PendingKeyKept;
use App\Models\Client;
use App\Models\ClientMove;
use Illuminate\Support\Facades\Log;

/**
 * Erases the private deploy keys still waiting in the database (creations and
 * moves that stopped and were never taken up again), untouched for more than
 * DAYS days. A key the servers already accept is first written in
 * DEPLOY_SSH_KEY (SettlePendingKey); when it cannot be, or while its run may
 * still succeed, it stays, and the next night tries again. For a key never
 * accepted, the run is forgotten too: « Relancer » then makes a new pair.
 */
final class ErasePendingKeys
{
    public const int DAYS = 7;

    public function __construct(private readonly SettlePendingKey $settlePendingKey) {}

    /**
     * How many keys were erased, and why the others stay; one line in the
     * log for each.
     *
     * @return array{erased: int, kept: list<string>}
     */
    public function handle(): array
    {
        $limit = now()->subDays(self::DAYS);
        $erased = 0;
        $kept = [];

        foreach ([Client::class, ClientMove::class] as $model) {
            foreach ($model::query()->whereNotNull('pending_deploy_key')->where('updated_at', '<', $limit)->orderBy('id')->get() as $row) {
                $context = ['repository' => $row->repository, 'table' => $row->getTable(), 'id' => $row->id, 'run' => $row->run_url];

                try {
                    $outcome = $this->settlePendingKey->handle($row);
                } catch (PendingKeyKept $exception) {
                    $kept[] = "{$row->repository} : {$exception->getMessage()}";
                    Log::warning('Pending deploy key kept', [...$context, 'reason' => $exception->getMessage()]);

                    continue;
                }

                // Conditional: not a row taken up again meanwhile.
                if ($model::query()->whereKey($row->id)->where('updated_at', '<', $limit)->update(['pending_deploy_key' => null, ...self::runAfter($row, $outcome)]) === 0) {
                    continue;
                }

                $erased++;
                Log::info('Pending deploy key erased', [...$context, 'key' => $outcome->value]);
            }
        }

        return ['erased' => $erased, 'kept' => $kept];
    }

    /**
     * What becomes of the row's run. Key accepted: « Relancer » goes on from
     * there. Otherwise the run is forgotten, for a new pair.
     *
     * @return array<string, mixed>
     */
    private static function runAfter(Client|ClientMove $row, PendingKeyOutcome $outcome): array
    {
        $forgetRun = ['run_id' => null, 'run_url' => null, 'run_status' => null];

        return match (true) {
            // Another step's run: never launched twice.
            ! $row->isAtKeyStep() => [],
            ! $outcome->wasAuthorized() => $forgetRun,
            $row instanceof Client => ['key_authorized_at' => now(), ...$forgetRun],
            default => ['run_status' => $row->run_status],
        };
    }
}
