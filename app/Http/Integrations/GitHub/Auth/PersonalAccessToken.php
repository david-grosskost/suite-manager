<?php

namespace App\Http\Integrations\GitHub\Auth;

use RuntimeException;

/**
 * A fine-grained token created by hand in GitHub (Settings > Developer
 * settings), limited to the repositories and rights it needs. GitHub offers no
 * API to create one: it is pasted in the .env (GITHUB_TOKEN,
 * GITHUB_ASSETS_TOKEN).
 */
final readonly class PersonalAccessToken implements GitHubCredentials
{
    public function __construct(
        private ?string $token,
        private string $variable = 'GITHUB_TOKEN',
    ) {}

    public function token(): string
    {
        if ($this->token === null || $this->token === '') {
            throw new RuntimeException("{$this->variable} is not set in the .env file.");
        }

        return $this->token;
    }
}
