<?php

namespace App\Http\Integrations\GitHub\Auth;

/**
 * Where the GitHub token comes from. Today a fine-grained personal token;
 * later an installation token of the company's GitHub App, without touching
 * the connector or the requests.
 */
interface GitHubCredentials
{
    public function token(): string;
}
