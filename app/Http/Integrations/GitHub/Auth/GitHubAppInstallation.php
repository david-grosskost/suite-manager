<?php

namespace App\Http\Integrations\GitHub\Auth;

use App\Http\Integrations\GitHub\Data\InstallationToken;
use App\Http\Integrations\GitHub\GitHubConnector;
use App\Http\Integrations\GitHub\Requests\CreateInstallationAccessToken;
use Illuminate\Contracts\Cache\Repository as Cache;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Contracts\Encryption\Encrypter;
use RuntimeException;

/**
 * The token of the GitHub App's installation on the david-grosskost account:
 * it acts on the repositories the installation covers, with the App's
 * permissions, and lasts one hour.
 *
 * Asked for with the App's JWT, then kept in the cache (encrypted, since the
 * cache is in the database) until 5 minutes before it expires.
 */
final readonly class GitHubAppInstallation implements GitHubCredentials
{
    /**
     * A cached token is dropped this long before GitHub's expiry, so a request
     * never leaves with a token about to expire.
     */
    public const int EXPIRY_MARGIN_MINUTES = 5;

    /**
     * @param  GitHubConnector  $app  authenticated as the App (GitHubAppJwt)
     */
    public function __construct(
        private GitHubConnector $app,
        private int $installationId,
        private Cache $cache,
        private Encrypter $encrypter,
    ) {}

    public function token(): string
    {
        if ($this->installationId <= 0) {
            throw new RuntimeException('GITHUB_APP_INSTALLATION_ID is not set in the .env file.');
        }

        return $this->cachedToken() ?? $this->newToken();
    }

    public function cacheKey(): string
    {
        return "github-app.installation-token.{$this->installationId}";
    }

    private function cachedToken(): ?string
    {
        $encrypted = $this->cache->get($this->cacheKey());

        if (! is_string($encrypted)) {
            return null;
        }

        try {
            return $this->encrypter->decryptString($encrypted);
        } catch (DecryptException) {
            // Written with another APP_KEY: ask GitHub for a new one.
            return null;
        }
    }

    private function newToken(): string
    {
        /** @var InstallationToken $token */
        $token = $this->app->send(new CreateInstallationAccessToken($this->installationId))->dto();

        $keepUntil = $token->expiresAt->subMinutes(self::EXPIRY_MARGIN_MINUTES);

        if ($keepUntil->isFuture()) {
            $this->cache->put($this->cacheKey(), $this->encrypter->encryptString($token->token), $keepUntil);
        }

        return $token->token;
    }
}
