<?php

namespace App\Console\Commands;

use App\Actions\Clients\ErasePendingKeys;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/**
 * Erases the deploy keys left waiting for more than 7 days by a creation or a
 * move never taken up again. Run every night by the scheduler.
 */
#[Signature('clients:erase-pending-keys')]
#[Description('Erase the pending deploy keys older than 7 days')]
final class ErasePendingKeysCommand extends Command
{
    /**
     * Execute the console command.
     */
    public function handle(ErasePendingKeys $erasePendingKeys): int
    {
        $this->components->info(__('clients.pending_keys.summary', [
            'count' => $erasePendingKeys->handle(),
            'days' => ErasePendingKeys::DAYS,
        ]));

        return self::SUCCESS;
    }
}
