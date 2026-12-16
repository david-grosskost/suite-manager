<?php

namespace Tests\Fakes;

use App\Http\Integrations\GitHub\Auth\GitHubCredentials;

/**
 * A fixed token, for tests where GitHub is a MockClient: no App key, no
 * exchange of a JWT.
 */
final readonly class FakeGitHubCredentials implements GitHubCredentials
{
    public function __construct(private string $token = 'test-token') {}

    public function token(): string
    {
        return $this->token;
    }
}
