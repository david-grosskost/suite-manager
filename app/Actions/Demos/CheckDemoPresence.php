<?php

namespace App\Actions\Demos;

use App\Enums\DemoStatus;
use App\Models\Demo;
use App\Support\DemoPresence;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Checks that a ready demo still answers at its address, to see the demos
 * deleted elsewhere than in the suite-manager. Nothing answers (unknown name,
 * connection refused, the reverse proxy's 404) three checks in a row: the demo
 * is missing. Anything answers again: it is ready again.
 */
final class CheckDemoPresence
{
    /**
     * Checks in a row with no answer before a demo is missing.
     */
    public const int MISSES_BEFORE_MISSING = 3;

    /**
     * What Traefik answers for an address no container serves.
     */
    private const string PROXY_NOT_FOUND = '404 page not found';

    /**
     * @param  bool  $dryRun  say what would change, without recording it
     */
    public function handle(Demo $demo, bool $dryRun = false): DemoPresence
    {
        $miss = $this->miss($demo);
        $missedChecks = $miss === null ? 0 : min($demo->missed_checks + 1, self::MISSES_BEFORE_MISSING);

        $after = match (true) {
            $miss === null => DemoStatus::Ready,
            $missedChecks >= self::MISSES_BEFORE_MISSING => DemoStatus::Missing,
            default => $demo->status,
        };

        $presence = new DemoPresence($demo->name(), $miss, $missedChecks, $demo->status, $after);

        if (! $dryRun) {
            $this->record($demo, $presence);
        }

        return $presence;
    }

    /**
     * Why nothing answered at the demo's address, null when something did
     * (SuiteCRM, an error page, a redirection: the demo is there).
     */
    private function miss(Demo $demo): ?string
    {
        try {
            $response = Http::withoutRedirecting()
                ->connectTimeout(10)
                ->timeout(20)
                ->get("https://{$demo->host()}/");
        } catch (ConnectionException) {
            return 'connection';
        }

        return $response->notFound() && trim($response->body()) === self::PROXY_NOT_FOUND ? 'not_found' : null;
    }

    /**
     * Records the check, unless a run started on the demo meanwhile.
     */
    private function record(Demo $demo, DemoPresence $presence): void
    {
        $updated = Demo::query()
            ->whereKey($demo->id)
            ->whereIn('status', [DemoStatus::Ready, DemoStatus::Missing])
            ->update(['missed_checks' => $presence->missedChecks, 'status' => $presence->after]);

        if ($updated === 0) {
            return;
        }

        $demo->refresh();

        if ($presence->changed()) {
            Log::info($presence->after === DemoStatus::Missing ? 'Demo missing' : 'Demo found again', ['demo' => $presence->demo]);
        }
    }
}
