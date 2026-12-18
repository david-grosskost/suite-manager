<?php

namespace App\Actions\Extensions;

use App\Actions\GitHub\ListPlatformRepositories;
use App\Http\Integrations\GitHub\Data\InstallationRepository;
use App\Http\Integrations\GitHub\Data\Release;
use App\Http\Integrations\GitHub\Data\Repository;
use App\Http\Integrations\GitHub\GitHubConnector;
use App\Http\Integrations\GitHub\Requests\GetFileContent;
use App\Http\Integrations\GitHub\Requests\GetLatestRelease;
use App\Models\Extension;
use Illuminate\Support\Carbon;
use RuntimeException;
use Saloon\Exceptions\Request\Statuses\NotFoundException;

/**
 * Brings the extensions in line with the suitecrm-ext-* repositories of the
 * GitHub App's installation: for each one, its composer.json (package,
 * description, the extensions it requires), the title of its README (the
 * name, until one is set in the page) and its latest release. The core's
 * composer.json tells which ones come with it (extra.suitecrm.required-extensions).
 *
 * The name set in the page, « par défaut » and « active » are never changed,
 * except that an extension no longer found is deactivated (kept, not deleted).
 */
final class SyncExtensions
{
    public const string PREFIX = 'suitecrm-ext-';

    /**
     * Not an extension: the model new ones are created from.
     */
    public const string TEMPLATE = 'suitecrm-extension-template';

    public function __construct(
        private readonly GitHubConnector $github,
        private readonly ListPlatformRepositories $listRepositories,
    ) {}

    /**
     * @return array{added: list<string>, updated: list<string>, missing: list<string>}
     *
     * @throws RuntimeException no extension repository found: nothing is changed
     */
    public function handle(): array
    {
        $repositories = array_values(array_filter(
            $this->listRepositories->handle(),
            fn (InstallationRepository $repository): bool => str_starts_with($repository->repository->name, self::PREFIX)
                && $repository->repository->name !== self::TEMPLATE,
        ));

        // An installation that no longer reaches them would deactivate them all.
        if ($repositories === []) {
            throw new RuntimeException(__('extensions.errors.no_repository'));
        }

        $coreExtensions = $this->coreExtensions();
        $now = Carbon::now();
        $report = ['added' => [], 'updated' => [], 'missing' => []];
        $found = [];

        foreach ($repositories as $installationRepository) {
            $repository = $installationRepository->repository;
            $slug = substr($repository->name, strlen(self::PREFIX));
            $found[] = $slug;

            $extension = Extension::query()->firstOrNew(['slug' => $slug]);
            $isNew = ! $extension->exists;
            $composer = $this->composer($repository);
            $release = $this->latestRelease($repository);

            $extension->fill([
                'package' => $this->text($composer['name'] ?? null) ?? "{$repository->owner}/{$repository->name}",
                'description' => $this->text($composer['description'] ?? null) ?? $extension->description,
                'repository' => $repository->name,
                'requires' => $this->requiredExtensions($composer, $slug),
                'latest_version' => $release?->tag,
                'released_at' => $release?->publishedAt,
                'provided_by_core' => $coreExtensions === null ? ($extension->provided_by_core ?? false) : in_array($slug, $coreExtensions, true),
                'missing_since' => null,
            ]);

            if (! $extension->name_customized) {
                $extension->name = $this->readmeTitle($repository) ?? $extension->name ?? $slug;
            }

            if ($isNew) {
                $extension->fill(['name_customized' => false, 'is_default' => false, 'active' => true]);
                $report['added'][] = $slug;
            } elseif ($extension->isDirty()) {
                $report['updated'][] = $slug;
            }

            $extension->synced_at = $now;
            $extension->save();
        }

        $gone = Extension::query()->whereNotIn('slug', $found)->whereNull('missing_since')->get();

        foreach ($gone as $extension) {
            $extension->update(['active' => false, 'missing_since' => $now]);
            $report['missing'][] = $extension->slug;
        }

        return $report;
    }

    /**
     * The extensions the core installs everywhere; null when its composer.json
     * cannot be read (they are then left as they are).
     *
     * @return list<string>|null
     */
    private function coreExtensions(): ?array
    {
        $composer = $this->composer(Repository::ofPlatform(config()->string('demos.repository')));
        $extra = $composer['extra'] ?? null;
        $required = is_array($extra) && is_array($extra['suitecrm'] ?? null) ? ($extra['suitecrm']['required-extensions'] ?? null) : null;

        return is_array($required) ? array_values(array_filter($required, 'is_string')) : null;
    }

    /**
     * Its composer.json, or nothing when there is none.
     *
     * @return array<mixed>
     */
    private function composer(Repository $repository): array
    {
        try {
            /** @var string $content */
            $content = $this->github->send(new GetFileContent($repository, 'composer.json'))->dto();
        } catch (NotFoundException) {
            return [];
        }

        $composer = json_decode($content, true);

        return is_array($composer) ? $composer : [];
    }

    /**
     * The extensions its composer.json requires: …/suitecrm-ext-<slug>.
     *
     * @param  array<mixed>  $composer
     * @return list<string>
     */
    private function requiredExtensions(array $composer, string $slug): array
    {
        $require = is_array($composer['require'] ?? null) ? $composer['require'] : [];
        $slugs = [];

        foreach (array_keys($require) as $package) {
            if (is_string($package) && preg_match('#/'.self::PREFIX.'([a-z0-9-]+)$#', $package, $matches) === 1 && $matches[1] !== $slug) {
                $slugs[] = $matches[1];
            }
        }

        return $slugs;
    }

    /**
     * The first title of its README, without the slug often written after
     * it: « # Application installable (`pwa`) ».
     */
    private function readmeTitle(Repository $repository): ?string
    {
        try {
            /** @var string $readme */
            $readme = $this->github->send(new GetFileContent($repository, 'README.md'))->dto();
        } catch (NotFoundException) {
            return null;
        }

        if (preg_match('/^#\s+(.+)$/m', $readme, $matches) !== 1) {
            return null;
        }

        $title = trim((string) preg_replace('/\s*\(`[^`]*`\)\s*$/', '', $matches[1]));

        return $title === '' ? null : mb_substr($title, 0, 255);
    }

    private function latestRelease(Repository $repository): ?Release
    {
        try {
            /** @var Release */
            return $this->github->send(new GetLatestRelease($repository))->dto();
        } catch (NotFoundException) {
            return null;
        }
    }

    private function text(mixed $value): ?string
    {
        return is_string($value) && trim($value) !== '' ? trim($value) : null;
    }
}
