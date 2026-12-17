<?php

use App\Support\Clients\ClientState;
use Carbon\CarbonImmutable;

/*
 * A client's production as read from GitHub: its slug, its address, and
 * whether its latest release is newer than the version deployed.
 */

function clientState(?string $deployed, ?string $release, ?string $deployedAt = null, ?string $releasedAt = null): ClientState
{
    return new ClientState(
        repository: 'suitecrm-client-acme',
        htmlUrl: 'https://github.com/example/suitecrm-client-acme',
        deployHost: 'vps-one.example.test',
        deployAddresses: ['203.0.113.7'],
        deployedVersion: $deployed,
        deployedAt: $deployedAt !== null ? CarbonImmutable::parse($deployedAt) : null,
        latestRelease: $release,
        releasedAt: $releasedAt !== null ? CarbonImmutable::parse($releasedAt) : null,
    );
}

it('takes the slug out of the repository name', function (): void {
    expect(clientState(null, null)->slug())->toBe('acme');
});

it('compares the release with the version deployed', function (?string $deployed, ?string $release, bool $newer): void {
    expect(clientState($deployed, $release)->releaseIsNewer())->toBe($newer);
})->with([
    'newer patch' => ['v0.2.0', 'v0.2.1', true],
    'newer minor, not by text' => ['v0.9.0', 'v0.10.0', true],
    'same version' => ['v0.2.0', 'v0.2.0', false],
    'release behind' => ['v0.3.0', 'v0.2.0', false],
    'never deployed' => [null, 'v0.1.0', false],
    'no release' => ['v0.1.0', null, false],
]);

it('compares by date when a branch was deployed', function (): void {
    expect(clientState('main', 'v0.2.0', '2026-12-01T10:00:00Z', '2026-12-02T10:00:00Z')->releaseIsNewer())->toBeTrue()
        ->and(clientState('main', 'v0.2.0', '2026-12-03T10:00:00Z', '2026-12-02T10:00:00Z')->releaseIsNewer())->toBeFalse();
});

it('comes back whole from the cache', function (): void {
    $state = clientState('v0.2.0', 'v0.3.0', '2026-12-01T10:00:00Z', '2026-12-02T10:00:00Z');

    expect(ClientState::fromArray($state->toArray()))->toEqual($state);
});
