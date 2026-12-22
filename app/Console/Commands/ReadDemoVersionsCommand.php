<?php

namespace App\Console\Commands;

use App\Actions\Demos\LatestCoreVersion;
use App\Actions\Demos\RecordDemoVersions;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use RuntimeException;
use Saloon\Exceptions\SaloonException;

/**
 * Reads the latest version of the core in GitHub, to offer « Mettre à jour »,
 * and records the version of the demos whose version is not known. Run every
 * ten minutes by the scheduler in production.
 */
#[Signature('demos:read-versions')]
#[Description('Read the latest core version, and record the version of each demo')]
final class ReadDemoVersionsCommand extends Command
{
    /**
     * Execute the console command.
     */
    public function handle(LatestCoreVersion $latestVersion, RecordDemoVersions $recordVersions): int
    {
        try {
            $latest = $latestVersion->refresh();
            $recorded = $recordVersions->handle();
        } catch (SaloonException|RuntimeException $exception) {
            report($exception);
            $this->components->error(__('demos.versions.failed'));

            return self::FAILURE;
        }

        $this->components->info(__('demos.versions.read', ['version' => $latest ?? '?', 'count' => $recorded]));

        return self::SUCCESS;
    }
}
