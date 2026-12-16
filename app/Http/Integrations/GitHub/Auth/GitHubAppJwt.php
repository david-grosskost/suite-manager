<?php

namespace App\Http\Integrations\GitHub\Auth;

use Carbon\CarbonImmutable;
use Firebase\JWT\JWT;
use OpenSSLAsymmetricKey;
use RuntimeException;

/**
 * The GitHub App itself: a short-lived JWT signed with the App's private key
 * (RS256). It only opens the /app endpoints, such as the one that hands out an
 * installation token (see GitHubAppInstallation).
 *
 * The key is read from a file and never leaves this class: it is not logged,
 * not put in an exception message, and the signing function marks it as a
 * sensitive parameter, so it does not show in stack traces.
 */
final readonly class GitHubAppJwt implements GitHubCredentials
{
    /**
     * GitHub refuses a JWT that lives more than 10 minutes.
     */
    public const int LIFETIME_SECONDS = 9 * 60;

    /**
     * Issued in the past, to absorb a clock that is a little ahead of GitHub's.
     */
    public const int CLOCK_DRIFT_SECONDS = 60;

    public function __construct(
        private int $appId,
        private string $privateKeyPath,
    ) {}

    public function token(): string
    {
        if ($this->appId <= 0) {
            throw new RuntimeException('GITHUB_APP_ID is not set in the .env file.');
        }

        $now = CarbonImmutable::now()->getTimestamp();

        return JWT::encode(
            [
                'iss' => (string) $this->appId,
                'iat' => $now - self::CLOCK_DRIFT_SECONDS,
                'exp' => $now + self::LIFETIME_SECONDS,
            ],
            $this->privateKey(),
            'RS256',
        );
    }

    private function privateKey(): OpenSSLAsymmetricKey
    {
        $path = $this->privateKeyPath;

        if (! is_file($path)) {
            throw new RuntimeException(
                "The GitHub App private key was not found at {$path} (GITHUB_APP_PRIVATE_KEY_PATH in the .env file)."
            );
        }

        $pem = is_readable($path) ? file_get_contents($path) : false;

        if ($pem === false) {
            throw new RuntimeException(
                "The GitHub App private key at {$path} cannot be read: check its owner and rights (GITHUB_APP_PRIVATE_KEY_PATH)."
            );
        }

        $key = openssl_pkey_get_private($pem);

        if ($key === false) {
            throw new RuntimeException(
                "The file at {$path} is not a valid private key: download a new one from the GitHub App settings (GITHUB_APP_PRIVATE_KEY_PATH)."
            );
        }

        return $key;
    }
}
