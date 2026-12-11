<?php

namespace App\Http\Integrations\GitHub\Auth;

use RuntimeException;

/**
 * A fine-grained token created by hand in GitHub (Settings > Developer
 * settings), limited to the platform's repositories, Actions read and write.
 * GitHub offers no API to create one: it is pasted in the .env (GITHUB_TOKEN).
 */
final readonly class PersonalAccessToken implements GitHubCredentials
{
    public function __construct(private ?string $token) {}

    public function token(): string
    {
        if ($this->token === null || $this->token === '') {
            throw new RuntimeException('GITHUB_TOKEN is not set in the .env file.');
        }

        return $this->token;
    }
}
