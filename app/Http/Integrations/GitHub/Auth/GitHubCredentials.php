<?php

namespace App\Http\Integrations\GitHub\Auth;

/**
 * Where the GitHub token comes from: the installation token of the GitHub App
 * (GitHubAppInstallation) when GITHUB_APP_ID is set, otherwise a fine-grained
 * personal token (PersonalAccessToken). The connector and the requests do not
 * change.
 */
interface GitHubCredentials
{
    public function token(): string;
}
