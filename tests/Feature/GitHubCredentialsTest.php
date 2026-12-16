<?php

use App\Http\Integrations\GitHub\Auth\GitHubAppInstallation;
use App\Http\Integrations\GitHub\Auth\GitHubCredentials;
use App\Http\Integrations\GitHub\Auth\PersonalAccessToken;

/*
 * Which credentials the GitHub connector gets, depending on the .env.
 */

it('uses the GitHub App when its id is set', function () {
    config([
        'services.github.app.id' => '6233861',
        'services.github.app.installation_id' => '193282552',
        'services.github.token' => null,
    ]);

    expect(app(GitHubCredentials::class))->toBeInstanceOf(GitHubAppInstallation::class);
});

it('keeps the personal token while the App id is empty', function () {
    config([
        'services.github.app.id' => null,
        'services.github.token' => 'test-token',
    ]);

    $credentials = app(GitHubCredentials::class);

    expect($credentials)->toBeInstanceOf(PersonalAccessToken::class)
        ->and($credentials->token())->toBe('test-token');
});
