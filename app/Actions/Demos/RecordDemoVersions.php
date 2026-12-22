<?php

namespace App\Actions\Demos;

use App\Enums\DemoStatus;
use App\Http\Integrations\GitHub\Data\Release;
use App\Http\Integrations\GitHub\Data\Repository;
use App\Http\Integrations\GitHub\GitHubConnector;
use App\Http\Integrations\GitHub\Requests\ListReleases;
use App\Models\Demo;
use App\Support\CoreVersion;
use Illuminate\Support\Carbon;

/**
 * Records the core's version of the demos whose version is not known: created
 * just now, or before the suite-manager kept it. « Créer une démo » deploys
 * the latest release: it is the newest one published when the demo was
 * launched. An update records its own (RefreshDemoProgress).
 */
final class RecordDemoVersions
{
    /**
     * Releases read, newest first: far beyond the age of the oldest demo.
     */
    private const int RELEASES = 100;

    public function __construct(private readonly GitHubConnector $github) {}

    /**
     * @return int how many demos got their version
     */
    public function handle(): int
    {
        $demos = Demo::query()
            ->whereNull('core_version')
            ->whereNotNull('launched_at')
            // The others have no SuiteCRM for sure, or are on their way to one.
            ->whereNotIn('status', [DemoStatus::Creating, DemoStatus::Failed, DemoStatus::Deleting])
            ->get();

        if ($demos->isEmpty()) {
            return 0;
        }

        /** @var list<Release> $releases */
        $releases = $this->github
            ->send(new ListReleases(Repository::ofPlatform(config()->string('demos.repository')), self::RELEASES))
            ->dto();

        $recorded = 0;

        foreach ($demos as $demo) {
            $version = $this->versionAt($releases, $demo->launched_at);

            if ($version !== null) {
                $demo->update(['core_version' => $version]);
                $recorded++;
            }
        }

        return $recorded;
    }

    /**
     * @param  list<Release>  $releases
     */
    private function versionAt(array $releases, ?Carbon $date): ?string
    {
        $release = collect($releases)
            ->filter(fn (Release $release): bool => $date !== null && $release->publishedAt->lessThanOrEqualTo($date))
            ->sortByDesc(fn (Release $release): int => $release->publishedAt->getTimestamp())
            ->first();

        return $release === null ? null : CoreVersion::fromTag($release->tag);
    }
}
