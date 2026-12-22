<?php

namespace App\Actions\Clients\Retire;

use App\Enums\ClientRetirementState;
use App\Models\ClientRetirement;
use App\Models\User;
use Illuminate\Support\Facades\Log;

/**
 * « Abandonner »: a retirement stopped before anything was removed is given
 * up, and the client's other actions are free again. Refused as soon as
 * « Retirer le client » was launched once: the staging goes without an
 * approval, so the client may already be partly removed, and only
 * « Relancer » leaves it in a known state.
 */
final class AbandonClientRetirement
{
    /**
     * False when it cannot be abandoned.
     */
    public function handle(ClientRetirement $retirement, User $user): bool
    {
        if (! $retirement->canAbandon()) {
            return false;
        }

        // Conditional: a « Relancer » sent at the same time wins or loses, never both.
        $updated = ClientRetirement::query()->whereKey($retirement->id)->where('state', ClientRetirementState::Failed)
            ->update(['state' => ClientRetirementState::Abandoned, 'finished_at' => now()]);
        $retirement->refresh();

        if ($updated === 0) {
            return false;
        }

        Log::info('Client retirement abandoned', [
            'repository' => $retirement->repository,
            'retirement' => $retirement->id,
            'by' => $user->name,
        ]);

        return true;
    }
}
