<?php

namespace App\Actions\SignOn;

use App\Models\SigningKey;
use RuntimeException;

/**
 * Creates the Ed25519 key pair of the links that open a demo's phpMyAdmin.
 * Once only: replacing it means every demo must be deployed again with the new
 * public key, so it has to be asked for.
 */
final class GenerateSignOnKey
{
    public function handle(bool $replace = false): SigningKey
    {
        $existing = SigningKey::signOn();

        if ($existing !== null && ! $replace) {
            throw new RuntimeException(__('signon.errors.exists'));
        }

        $pair = sodium_crypto_sign_keypair();

        $key = SigningKey::query()->updateOrCreate(['name' => SigningKey::SIGNON], [
            'public_key' => base64_encode(sodium_crypto_sign_publickey($pair)),
            'secret_key' => base64_encode(sodium_crypto_sign_secretkey($pair)),
        ]);

        sodium_memzero($pair);

        return $key;
    }
}
