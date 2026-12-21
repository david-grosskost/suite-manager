<?php

namespace App\Console\Commands;

use App\Actions\Clients\RefreshClientSnapshots;
use App\Support\Clients\ClientRefresh;
use App\Support\GitHub\GitHubFailure;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Throwable;

/**
 * Reads every client's production in GitHub and records it as its snapshot,
 * which the pages read. Run every 10 minutes by the scheduler in production.
 */
#[Signature('clients:refresh')]
#[Description('Read the clients\' productions in GitHub and record them for the pages')]
final class RefreshClientsCommand extends Command
{
    /**
     * Execute the console command.
     */
    public function handle(RefreshClientSnapshots $refreshSnapshots, ClientRefresh $refresh): int
    {
        // « Actualiser » is at work: the same reading, once.
        if (! $refresh->start()) {
            $this->components->info(__('clients.command.already_running'));

            return self::SUCCESS;
        }

        try {
            $states = $refreshSnapshots->handle();
        } catch (Throwable $exception) {
            $this->components->error(GitHubFailure::reason($exception));

            return self::FAILURE;
        } finally {
            $refresh->release();
        }

        $failed = count(array_filter($states, fn ($state): bool => $state->error !== null));

        $this->components->info(__('clients.command.summary', ['count' => count($states), 'failed' => $failed]));

        return $failed === 0 ? self::SUCCESS : self::FAILURE;
    }
}
