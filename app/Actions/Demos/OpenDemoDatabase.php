<?php

namespace App\Actions\Demos;

use App\Models\Demo;
use App\Models\SigningKey;
use App\Models\User;
use App\Support\SignOn\SignOnToken;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Log;
use RuntimeException;

/**
 * The address that opens a demo's phpMyAdmin already signed in: a link signed
 * with the suite-manager's key, valid one minute and once, that the demo's
 * signon.php checks with the public key it received when it was deployed.
 * Each opening goes to the application's log (who, which demo, when).
 */
final class OpenDemoDatabase
{
    public function handle(Demo $demo, User $user): string
    {
        $key = SigningKey::signOn();

        if ($key === null) {
            throw new RuntimeException(__('demos.database.no_key'));
        }

        $secretKey = base64_decode($key->secret_key, true);

        if ($secretKey === false || strlen($secretKey) !== SODIUM_CRYPTO_SIGN_SECRETKEYBYTES) {
            throw new RuntimeException(__('demos.database.no_key'));
        }

        $token = SignOnToken::issue($secretKey, $demo->name(), $user->email, CarbonImmutable::now()->getTimestamp());
        sodium_memzero($secretKey);

        Log::info('Demo database opened', [
            'user' => $user->email,
            'demo' => $demo->name(),
        ]);

        return "https://db-{$demo->host()}/signon.php?token={$token}";
    }
}
