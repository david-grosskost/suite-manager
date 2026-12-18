<?php

namespace App\Console\Commands;

use App\Actions\Extensions\SyncExtensions;
use App\Support\Extensions\ExtensionSyncStatus;
use App\Support\GitHub\GitHubFailure;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Throwable;

/**
 * Reads the extensions in the suitecrm-ext-* repositories (SyncExtensions).
 * Run every night by the scheduler, so that a new extension shows by itself.
 */
#[Signature('extensions:sync')]
#[Description('Read the SuiteCRM extensions from their GitHub repositories')]
final class SyncExtensionsCommand extends Command
{
    /**
     * Execute the console command.
     */
    public function handle(SyncExtensions $syncExtensions, ExtensionSyncStatus $status): int
    {
        $status->start();

        try {
            $report = $syncExtensions->handle();
        } catch (Throwable $exception) {
            $reason = GitHubFailure::reason($exception);
            $status->fail($reason);
            $this->components->error($reason);

            return self::FAILURE;
        }

        $status->finish();

        $this->components->info(__('extensions.command.summary', [
            'added' => count($report['added']),
            'updated' => count($report['updated']),
            'missing' => count($report['missing']),
        ]));

        foreach (['added', 'updated', 'missing'] as $kind) {
            if ($report[$kind] !== []) {
                $this->components->twoColumnDetail(__("extensions.command.{$kind}"), implode(', ', $report[$kind]));
            }
        }

        return self::SUCCESS;
    }
}
