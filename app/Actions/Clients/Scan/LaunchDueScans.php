<?php

namespace App\Actions\Clients\Scan;

use App\Exceptions\ClientScanRefused;
use App\Models\ClientScan;
use App\Models\ClientSnapshot;
use App\Support\Clients\ScanSlot;
use App\Support\GitHub\GitHubFailure;
use Carbon\CarbonImmutable;
use Throwable;

/**
 * Launches the weekly scan of the clients whose slot came with no scan
 * launched since (by the scheduler or a person, whatever it gave), the one
 * waiting for the longest first. A few at a time: the others wait for the
 * next pass. One that fails neither stops nor delays the others.
 */
final class LaunchDueScans
{
    /**
     * Scans launched per pass, so as not to flood GitHub.
     */
    public const int MAX_LAUNCHES = 3;

    public function __construct(
        private readonly StartClientScan $startScan,
        private readonly CloseAbandonedScans $closeAbandoned,
    ) {}

    /**
     * @return array{launched: list<string>, failed: array<string, string>} the repositories launched, and why others could not be
     */
    public function handle(): array
    {
        $this->closeAbandoned->handle();

        $launched = [];
        $failed = [];

        foreach ($this->due() as $snapshot) {
            if (count($launched) >= self::MAX_LAUNCHES) {
                break;
            }

            try {
                $this->startScan->handle($snapshot->toState());
                $launched[] = $snapshot->repository;
            } catch (ClientScanRefused) {
                // Nothing to scan, or not now: not a failure.
                continue;
            } catch (Throwable $exception) {
                $failed[$snapshot->repository] = GitHubFailure::reason($exception);
            }
        }

        return ['launched' => $launched, 'failed' => $failed];
    }

    /**
     * @return list<ClientSnapshot>
     */
    private function due(): array
    {
        $now = CarbonImmutable::now();
        $lastLaunches = ClientScan::query()->selectRaw('repository, max(created_at) as launched_at')->groupBy('repository')->toBase()->pluck('launched_at', 'repository');
        $slot = fn (ClientSnapshot $snapshot): CarbonImmutable => (new ScanSlot($snapshot->repository))->lastPassed($now);

        return array_values(ClientSnapshot::query()->whereNotNull('deployed_version')->get()
            ->filter(function (ClientSnapshot $snapshot) use ($lastLaunches, $slot): bool {
                $last = $lastLaunches[$snapshot->repository] ?? null;

                return ! is_string($last) || CarbonImmutable::parse($last)->lessThan($slot($snapshot));
            })
            ->sortBy(fn (ClientSnapshot $snapshot): int => $slot($snapshot)->getTimestamp())
            ->all());
    }
}
