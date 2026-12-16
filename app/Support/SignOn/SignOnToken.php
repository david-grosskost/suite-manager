<?php

namespace App\Support\SignOn;

/**
 * The token of a link that opens a demo's phpMyAdmin, in the exact format its
 * signon.php checks (devkit instance/compose.yaml):
 * base64url(JSON payload) "." base64url(Ed25519 signature of the payload's
 * bytes), payload {"instance", "user", "exp", "jti"}.
 */
final class SignOnToken
{
    /**
     * Valid this long: signon.php accepts at most 120 seconds.
     */
    public const int LIFETIME_SECONDS = 60;

    /**
     * @param  non-empty-string  $secretKey  the 64-byte Ed25519 secret key (binary)
     * @param  string  $instance  the demo's APP_SLUG, such as demo-atelier-martin
     * @param  string  $user  who opens it (e-mail), shown in phpMyAdmin's logs
     */
    public static function issue(#[\SensitiveParameter] string $secretKey, string $instance, string $user, int $now): string
    {
        $payload = json_encode([
            'instance' => $instance,
            'user' => $user,
            'exp' => $now + self::LIFETIME_SECONDS,
            // Used once: 32 characters among [0-9a-f].
            'jti' => bin2hex(random_bytes(16)),
        ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

        return self::base64Url($payload).'.'.self::base64Url(sodium_crypto_sign_detached($payload, $secretKey));
    }

    /**
     * URL-safe base64 without padding.
     */
    public static function base64Url(string $bytes): string
    {
        return rtrim(strtr(base64_encode($bytes), '+/', '-_'), '=');
    }
}
