<?php

namespace App\Actions\Demos;

use App\Models\Demo;
use App\Models\User;
use Illuminate\Support\Facades\Log;

/**
 * The password of a demo's mailbox, for someone who sees the demo (the
 * salesperson hands it to the prospect). Each time is written in the log:
 * who, which demo; never the password.
 */
final class RevealMailboxPassword
{
    /**
     * Null for a demo created before: its password was chosen on the server.
     */
    public function handle(Demo $demo, User $user): ?string
    {
        if ($demo->mailpit_password === null) {
            return null;
        }

        Log::info('Demo mailbox password shown', [
            'user' => $user->email,
            'demo' => $demo->name(),
        ]);

        return $demo->mailpit_password;
    }
}
