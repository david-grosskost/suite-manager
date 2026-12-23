<?php

namespace App\Console\Commands;

use App\Actions\Clients\Scan\LaunchDueScans;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/**
 * Launches the weekly scans that are due. Run every hour by the scheduler in
 * production.
 */
#[Signature('clients:scan')]
#[Description('Scan the image in production of the clients whose weekly slot came')]
final class ScanClientsCommand extends Command
{
    /**
     * Execute the console command.
     */
    public function handle(LaunchDueScans $launchDue): int
    {
        $result = $launchDue->handle();

        foreach ($result['failed'] as $repository => $reason) {
            $this->components->error("{$repository} : {$reason}");
        }

        $this->components->info(__('clients.scans.command', ['count' => count($result['launched']), 'failed' => count($result['failed'])]));

        return $result['failed'] === [] ? self::SUCCESS : self::FAILURE;
    }
}
