<?php

namespace App\Http\Integrations\GitHub\Data;

/**
 * The key a repository's Actions secrets are encrypted with (libsodium sealed
 * box): only GitHub can open them.
 */
final readonly class RepositoryPublicKey
{
    /**
     * @param  string  $key  the public key, base64-encoded
     */
    public function __construct(
        public string $keyId,
        public string $key,
    ) {}
}
