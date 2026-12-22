<?php

namespace App\Actions\Clients\Move;

use App\Enums\ClientMoveState;
use App\Enums\ClientRunStatus;
use App\Models\ClientMove;
use App\Models\ClientRun;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * « Abandonner »: a move stopped on a step is given up. Its pending deploy
 * key is erased and the client's other actions are free again, even when its
 * GitHub run was never followed to its end. The servers and GitHub stay as
 * they are: ClientMove::leftovers() says what may be left to do by hand.
 */
final class AbandonClientMove
{
    /**
     * False when the move is not stopped (at work, over, already abandoned).
     */
    public function handle(ClientMove $move, User $user): bool
    {
        $abandoned = DB::transaction(function () use ($move): bool {
            // Conditional: a « Relancer » sent at the same time wins or loses, never both.
            $updated = ClientMove::query()->whereKey($move->id)->where('state', ClientMoveState::Failed)->update([
                'state' => ClientMoveState::Abandoned,
                'pending_deploy_key' => null,
                'finished_at' => now(),
            ]);

            if ($updated === 0) {
                return false;
            }

            // A run no job follows any more would keep the client busy for ever.
            if ($move->run_id !== null) {
                ClientRun::query()->where('repository', $move->repository)->where('run_id', $move->run_id)->inProgress()
                    ->update(['status' => ClientRunStatus::Lost, 'finished_at' => now()]);
            }

            return true;
        });

        $move->refresh();

        if ($abandoned) {
            Log::info('Client move abandoned', [
                'repository' => $move->repository,
                'move' => $move->id,
                'step' => $move->step->value,
                'by' => $user->name,
                'run' => $move->run_url,
            ]);
        }

        return $abandoned;
    }
}
