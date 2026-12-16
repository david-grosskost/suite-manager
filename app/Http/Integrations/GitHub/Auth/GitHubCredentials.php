<?php

namespace App\Http\Integrations\GitHub\Auth;

/**
 * Where the GitHub token comes from: the installation token of the GitHub App
 * (GitHubAppInstallation). Behind an interface so that the tests can give a
 * fixed token without the App's key.
 */
interface GitHubCredentials
{
    public function token(): string;
}
