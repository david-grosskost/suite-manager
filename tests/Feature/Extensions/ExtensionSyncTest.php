<?php

use App\Actions\Extensions\SyncExtensions;
use App\Actions\GitHub\ListPlatformRepositories;
use App\Http\Integrations\GitHub\GitHubConnector;
use App\Http\Integrations\GitHub\Requests\GetFileContent;
use App\Http\Integrations\GitHub\Requests\GetLatestRelease;
use App\Http\Integrations\GitHub\Requests\ListInstallationRepositories;
use App\Models\Extension;
use Saloon\Http\Faking\MockClient;
use Saloon\Http\Faking\MockResponse;
use Saloon\Http\PendingRequest;
use Tests\Fakes\FakeGitHubCredentials;

/*
 * The extensions read in the suitecrm-ext-* repositories, against MockClient
 * (no network). The migration has already written the enum's extensions.
 */

beforeEach(fn () => config(['services.github.owner' => 'example', 'demos.repository' => 'suitecrm-core']));

/**
 * GitHub with these repositories and their files.
 *
 * @param  array<string, array{composer?: array<mixed>, readme?: string, release?: string}>  $repositories  by name
 * @param  list<string>  $coreExtensions  extra.suitecrm.required-extensions of the core
 */
function extensionRepositories(array $repositories, array $coreExtensions = ['upstream-fixes', 'french-locale']): MockClient
{
    $names = ['suitecrm-core', 'suitecrm-extension-template', ...array_keys($repositories)];
    $repositories['suitecrm-core'] = ['composer' => ['name' => 'example/suitecrm-core', 'extra' => ['suitecrm' => ['required-extensions' => $coreExtensions]]]];

    $repositoryOf = function (PendingRequest $request): string {
        preg_match('#/repos/example/([^/]+)/#', $request->getUrl(), $matches);

        return $matches[1] ?? '';
    };

    return new MockClient([
        ListInstallationRepositories::class => MockResponse::make([
            'total_count' => count($names),
            'repositories' => array_map(fn (string $name): array => [
                'name' => $name, 'archived' => false, 'owner' => ['login' => 'example'], 'html_url' => "https://github.com/example/{$name}",
            ], $names),
        ]),
        GetFileContent::class => function (PendingRequest $request) use ($repositories, $repositoryOf): MockResponse {
            $repository = $repositories[$repositoryOf($request)] ?? [];
            $content = str_ends_with($request->getUrl(), '/composer.json')
                ? (isset($repository['composer']) ? json_encode($repository['composer']) : null)
                : ($repository['readme'] ?? null);

            return $content === null || $content === false
                ? MockResponse::make(['message' => 'Not Found'], 404)
                : MockResponse::make(['content' => base64_encode($content)]);
        },
        GetLatestRelease::class => function (PendingRequest $request) use ($repositories, $repositoryOf): MockResponse {
            $tag = $repositories[$repositoryOf($request)]['release'] ?? null;

            return $tag === null
                ? MockResponse::make(['message' => 'Not Found'], 404)
                : MockResponse::make(['tag_name' => $tag, 'published_at' => '2026-12-15T10:00:00Z', 'html_url' => 'https://github.com/x']);
        },
    ]);
}

/**
 * @return array{added: list<string>, updated: list<string>, missing: list<string>}
 */
function syncExtensions(MockClient $mockClient): array
{
    $github = (new GitHubConnector(new FakeGitHubCredentials))->withMockClient($mockClient);

    return (new SyncExtensions($github, new ListPlatformRepositories($github)))->handle();
}

/**
 * The repositories of the enum's extensions, unchanged on GitHub.
 *
 * @return array<string, array{composer: array<mixed>}>
 */
function knownRepositories(): array
{
    $repositories = [];

    foreach (Extension::query()->pluck('slug') as $slug) {
        $repositories["suitecrm-ext-{$slug}"] = ['composer' => ['name' => "example/suitecrm-ext-{$slug}", 'description' => "About {$slug}"]];
    }

    return $repositories;
}

it('adds a new extension with its package, description, name, dependency and release', function (): void {
    $report = syncExtensions(extensionRepositories([
        ...knownRepositories(),
        'suitecrm-ext-contact-lastname-uppercase' => [
            'composer' => [
                'name' => 'example/suitecrm-ext-contact-lastname-uppercase',
                'description' => 'Nom de famille des contacts toujours en majuscules.',
                'require' => ['php' => '>=8.4', 'example/suitecrm-ext-french-locale' => '^0.1'],
            ],
            'readme' => "# Nom en majuscules (`contact-lastname-uppercase`)\n\nLe nom…",
            'release' => 'v0.2.0',
        ],
    ]));

    $extension = Extension::query()->where('slug', 'contact-lastname-uppercase')->sole();

    expect($report['added'])->toBe(['contact-lastname-uppercase'])
        ->and($report['missing'])->toBe([])
        ->and($extension->name)->toBe('Nom en majuscules')
        ->and($extension->description)->toBe('Nom de famille des contacts toujours en majuscules.')
        ->and($extension->package)->toBe('example/suitecrm-ext-contact-lastname-uppercase')
        ->and($extension->repository)->toBe('suitecrm-ext-contact-lastname-uppercase')
        ->and($extension->requires)->toBe(['french-locale'])
        ->and($extension->latest_version)->toBe('v0.2.0')
        ->and($extension->released_at?->toIso8601String())->toBe('2026-12-15T10:00:00+00:00')
        ->and($extension->provided_by_core)->toBeFalse()
        ->and($extension->is_default)->toBeFalse()
        ->and($extension->active)->toBeTrue()
        ->and(Extension::query()->where('slug', 'extension-template')->exists())->toBeFalse();
});

it('updates an extension and tells which ones come with the core', function (): void {
    $repositories = knownRepositories();
    $repositories['suitecrm-ext-pwa']['release'] = 'v1.0.0';

    $report = syncExtensions(extensionRepositories($repositories, coreExtensions: ['upstream-fixes', 'french-locale', 'pwa']));

    $pwa = Extension::query()->where('slug', 'pwa')->sole();

    expect($report['updated'])->toContain('pwa')
        ->and($pwa->latest_version)->toBe('v1.0.0')
        ->and($pwa->description)->toBe('About pwa')
        ->and($pwa->provided_by_core)->toBeTrue()
        ->and($pwa->synced_at)->not->toBeNull();
});

it('never overwrites the name, « par défaut » and « active » set in the page', function (): void {
    $extension = Extension::factory()->byDefault()->inactive()->create([
        'slug' => 'opportunity-scores', 'name' => 'Score des affaires', 'name_customized' => true,
    ]);

    syncExtensions(extensionRepositories([
        ...knownRepositories(),
        'suitecrm-ext-opportunity-scores' => ['composer' => ['description' => 'Scores.'], 'readme' => '# Opportunity scores'],
    ]));

    $extension->refresh();

    expect($extension->name)->toBe('Score des affaires')
        ->and($extension->is_default)->toBeTrue()
        ->and($extension->active)->toBeFalse()
        ->and($extension->description)->toBe('Scores.');
});

it('follows the README title while no name is set in the page', function (): void {
    Extension::factory()->create(['slug' => 'opportunity-scores', 'name' => 'Old title']);

    syncExtensions(extensionRepositories([
        ...knownRepositories(),
        'suitecrm-ext-opportunity-scores' => ['readme' => '# Scores des affaires'],
    ]));

    expect(Extension::query()->where('slug', 'opportunity-scores')->value('name'))->toBe('Scores des affaires');
});

it('deactivates an extension gone from GitHub, and keeps it', function (): void {
    $repositories = knownRepositories();
    unset($repositories['suitecrm-ext-login-background']);

    $report = syncExtensions(extensionRepositories($repositories));

    $gone = Extension::query()->where('slug', 'login-background')->sole();

    expect($report['missing'])->toBe(['login-background'])
        ->and($gone->active)->toBeFalse()
        ->and($gone->missing_since)->not->toBeNull();

    // Back on GitHub: no longer missing, still off until someone turns it on.
    syncExtensions(extensionRepositories(knownRepositories()));

    expect($gone->refresh()->missing_since)->toBeNull()
        ->and($gone->active)->toBeFalse();
});

it('changes nothing when no extension repository is found', function (): void {
    expect(fn () => syncExtensions(extensionRepositories([])))->toThrow(RuntimeException::class);

    expect(Extension::query()->where('active', false)->count())->toBe(0);
});
