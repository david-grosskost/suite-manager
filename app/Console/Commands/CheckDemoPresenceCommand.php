<?php

namespace App\Console\Commands;

use App\Actions\Demos\CheckDemoPresence;
use App\Enums\DemoStatus;
use App\Models\Demo;
use App\Support\DemoPresence;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/**
 * Checks that every ready (or missing) demo still answers at its address: a
 * demo deleted elsewhere than in the suite-manager is shown as missing after
 * three checks in a row with no answer. Run every hour by the scheduler in
 * production. --dry-run says what would change, without recording anything.
 */
#[Signature('demos:check-presence {--dry-run : Say what would change, without recording}')]
#[Description('Check that the ready demos still answer at their address')]
final class CheckDemoPresenceCommand extends Command
{
    /**
     * Execute the console command.
     */
    public function handle(CheckDemoPresence $checkPresence): int
    {
        $dryRun = $this->option('dry-run') === true;

        $results = Demo::query()
            ->whereIn('status', [DemoStatus::Ready, DemoStatus::Missing])
            ->orderBy('slug')
            ->get()
            ->map(fn (Demo $demo): DemoPresence => $checkPresence->handle($demo, $dryRun))
            ->all();

        if ($results !== []) {
            $this->table(
                [__('demos.presence.demo'), __('demos.presence.answer'), __('demos.presence.misses'), __('demos.presence.status')],
                array_map(fn (DemoPresence $presence): array => [
                    $presence->demo,
                    $presence->answered() ? __('demos.presence.answered') : __("demos.presence.miss.{$presence->miss}"),
                    $presence->missedChecks.' / '.CheckDemoPresence::MISSES_BEFORE_MISSING,
                    $presence->changed()
                        ? __("demos.status.{$presence->before->value}").' → '.__("demos.status.{$presence->after->value}")
                        : __("demos.status.{$presence->after->value}"),
                ], $results),
            );
        }

        $changed = count(array_filter($results, fn (DemoPresence $presence): bool => $presence->changed()));

        $this->components->info(__($dryRun ? 'demos.presence.dry_run_summary' : 'demos.presence.summary', [
            'count' => count($results),
            'changed' => $changed,
        ]));

        return self::SUCCESS;
    }
}
