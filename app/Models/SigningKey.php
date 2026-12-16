<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * A signing key pair of the suite-manager (Ed25519, libsodium). The secret
 * key is kept in the database, encrypted with APP_KEY: it is saved with the
 * nightly backup, readable by every container, and never leaves the
 * suite-manager. Only the public key is published (GitHub variable).
 *
 * @property int $id
 * @property string $name
 * @property string $public_key base64 of the 32-byte public key
 * @property string $secret_key base64 of the 64-byte secret key (decrypted)
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
#[Fillable(['name', 'public_key', 'secret_key'])]
#[Hidden(['secret_key'])]
class SigningKey extends Model
{
    /**
     * The pair of the links that open a demo's phpMyAdmin (signon.php).
     */
    public const string SIGNON = 'phpmyadmin-signon';

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'secret_key' => 'encrypted',
        ];
    }

    /**
     * The phpMyAdmin sign-on pair, if it was generated.
     */
    public static function signOn(): ?self
    {
        return self::query()->where('name', self::SIGNON)->first();
    }
}
