<?php

use App\Http\Integrations\GitHub\Auth\GitHubAppInstallation;
use App\Http\Integrations\GitHub\Auth\GitHubCredentials;

/*
 * The GitHub connector always acts as the GitHub App.
 */

it('acts as the GitHub App', function () {
    config([
        'services.github.app.id' => '6233861',
        'services.github.app.installation_id' => '193282552',
    ]);

    expect(app(GitHubCredentials::class))->toBeInstanceOf(GitHubAppInstallation::class);
});

it('says which setting is missing when the App is not set up', function () {
    config([
        'services.github.app.id' => '6233861',
        'services.github.app.installation_id' => null,
    ]);

    app(GitHubCredentials::class)->token();
})->throws(RuntimeException::class, 'GITHUB_APP_INSTALLATION_ID');

it('says when the App id is missing', function () {
    config([
        'services.github.app.id' => null,
        'services.github.app.installation_id' => '193282552',
        'services.github.app.private_key_path' => 'tests/missing.pem',
    ]);

    // The JWT is signed before the installation token is asked for.
    app(GitHubCredentials::class)->token();
})->throws(RuntimeException::class, 'GITHUB_APP_ID');
