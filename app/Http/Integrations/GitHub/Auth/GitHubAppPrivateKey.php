<?php

namespace App\Http\Integrations\GitHub\Auth;

use OpenSSLAsymmetricKey;
use RuntimeException;

/**
 * The GitHub App's private key, read from its file (GITHUB_APP_PRIVATE_KEY_PATH).
 * It signs the App's JWT, and its content is copied, encrypted, into the
 * SuiteCRM repositories so that their release workflow can act as the App.
 *
 * Its content never goes into a log, an exception message or an output: only
 * the path appears in the errors.
 */
final readonly class GitHubAppPrivateKey
{
    public function __construct(private string $path) {}

    /**
     * The key, to sign with.
     */
    public function signingKey(): OpenSSLAsymmetricKey
    {
        $key = openssl_pkey_get_private($this->contents());

        if ($key === false) {
            throw $this->invalid();
        }

        return $key;
    }

    /**
     * The PEM text of the key, checked to be a private key.
     */
    public function contents(): string
    {
        $path = $this->path;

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

        if (openssl_pkey_get_private($pem) === false) {
            throw $this->invalid();
        }

        return $pem;
    }

    private function invalid(): RuntimeException
    {
        return new RuntimeException(
            "The file at {$this->path} is not a valid private key: download a new one from the GitHub App settings (GITHUB_APP_PRIVATE_KEY_PATH)."
        );
    }
}
