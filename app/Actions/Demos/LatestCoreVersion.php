<?php

namespace App\Actions\Demos;

use App\Http\Integrations\GitHub\Data\Release;
use App\Http\Integrations\GitHub\Data\Repository;
use App\Http\Integrations\GitHub\GitHubConnector;
use App\Http\Integrations\GitHub\Requests\GetLatestRelease;
use App\Support\CoreVersion;
use Illuminate\Contracts\Cache\Repository as Cache;

/**
 * The latest published version of the core, the one a demo can be updated
 * to. The pages only read the cache: GitHub is asked by the scheduler
 * (demos:read-versions, every ten minutes), so that a page never waits for it.
 */
final class LatestCoreVersion
{
    private const string KEY = 'demos.latest-core-version';

    public function __construct(
        private readonly GitHubConnector $github,
        private readonly Cache $cache,
    ) {}

    /**
     * Null until it was read once: no update is offered then.
     */
    public function handle(): ?string
    {
        $version = $this->cache->get(self::KEY);

        return is_string($version) ? $version : null;
    }

    /**
     * Ask GitHub again. A failure keeps the version known (exception thrown).
     */
    public function refresh(): ?string
    {
        /** @var Release $release */
        $release = $this->github
            ->send(new GetLatestRelease(Repository::ofPlatform(config()->string('demos.repository'))))
            ->dto();

        $version = CoreVersion::fromTag($release->tag);

        if ($version !== null) {
            $this->cache->forever(self::KEY, $version);
        }

        return $this->handle();
    }
}
