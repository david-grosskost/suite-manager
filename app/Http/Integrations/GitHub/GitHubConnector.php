<?php

namespace App\Http\Integrations\GitHub;

use App\Http\Integrations\GitHub\Auth\GitHubCredentials;
use Saloon\Contracts\Authenticator;
use Saloon\Http\Auth\TokenAuthenticator;
use Saloon\Http\Connector;
use Saloon\Traits\Plugins\AlwaysThrowOnErrors;

/**
 * The GitHub REST API, used to launch and follow the platform's workflows.
 * Any error status throws a Saloon RequestException.
 */
final class GitHubConnector extends Connector
{
    use AlwaysThrowOnErrors;

    public function __construct(private readonly GitHubCredentials $credentials) {}

    public function resolveBaseUrl(): string
    {
        return 'https://api.github.com';
    }

    /**
     * @return array<string, string>
     */
    protected function defaultHeaders(): array
    {
        return [
            'Accept' => 'application/vnd.github+json',
            'X-GitHub-Api-Version' => '2022-11-28',
        ];
    }

    protected function defaultAuth(): Authenticator
    {
        return new TokenAuthenticator($this->credentials->token());
    }
}
