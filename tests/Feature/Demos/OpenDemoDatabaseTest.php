<?php

use App\Actions\Demos\OpenDemoDatabase;
use App\Actions\SignOn\GenerateSignOnKey;
use App\Enums\PermissionName;
use App\Enums\RoleName;
use App\Models\Demo;
use App\Models\SigningKey;
use App\Models\User;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Inertia\Testing\AssertableInertia as Assert;
use Symfony\Component\Console\Output\BufferedOutput;

/*
 * The « Ouvrir la base » button: a link to the demo's phpMyAdmin, signed with
 * the suite-manager's key, that the demo's signon.php (devkit
 * instance/compose.yaml) checks with the public key.
 */

/**
 * signon.php's checks, step for step: base64url decoding, Ed25519 signature
 * of the payload's bytes, exp between now and now + 120 s, the instance, a
 * jti of 16 to 64 [A-Za-z0-9_-] used once. Gives the claims, or why it
 * refuses, as signon.php writes it in its log.
 *
 * @param  list<string>  $usedIds  the jti already seen, as signon.php keeps them
 * @return array<string, mixed>|string
 */
function signonCheck(string $token, string $publicKey, string $instance, int $now, array &$usedIds = []): array|string
{
    $b64url = fn (string $s): string|false => base64_decode(strtr($s, '-_', '+/'), true);

    $key = base64_decode($publicKey, true);
    if ($key === false || strlen($key) !== SODIUM_CRYPTO_SIGN_PUBLICKEYBYTES) {
        return 'no valid public key';
    }
    $parts = explode('.', $token);
    if (count($parts) !== 2) {
        return 'malformed token';
    }
    $payload = $b64url($parts[0]);
    $signature = $b64url($parts[1]);
    if ($payload === false || $signature === false
        || strlen($signature) !== SODIUM_CRYPTO_SIGN_BYTES
        || ! sodium_crypto_sign_verify_detached($signature, $payload, $key)) {
        return 'bad signature';
    }
    $claims = json_decode($payload, true);
    if (! is_array($claims)) {
        return 'bad payload';
    }
    $exp = (int) ($claims['exp'] ?? 0);
    if ($exp < $now || $exp > $now + 120) {
        return 'expired';
    }
    if (($claims['instance'] ?? '') !== $instance) {
        return 'other instance';
    }
    $jti = (string) ($claims['jti'] ?? '');
    if (! preg_match('/^[A-Za-z0-9_-]{16,64}$/', $jti)) {
        return 'bad jti';
    }
    if (in_array($jti, $usedIds, true)) {
        return 'token already used';
    }
    $usedIds[] = $jti;

    return $claims;
}

/**
 * The token of a link the action gave.
 */
function tokenOf(string $url): string
{
    parse_str((string) parse_url($url, PHP_URL_QUERY), $query);

    return is_string($query['token'] ?? null) ? $query['token'] : '';
}

beforeEach(function (): void {
    config(['demos.domain' => 'demo.example.test']);
    $this->key = app(GenerateSignOnKey::class)->handle();
    $this->demo = Demo::factory()->ready()->create(['slug' => 'atelier-martin']);
    $this->user = User::factory()->withRole(RoleName::Support)->create(['email' => 'support@example.test']);
});

it('signs a link that the demo\'s signon.php accepts', function (): void {
    $this->freezeTime();

    $url = app(OpenDemoDatabase::class)->handle($this->demo, $this->user);

    expect($url)->toStartWith('https://db-demo-atelier-martin.demo.example.test/signon.php?token=');

    $token = tokenOf($url);
    expect($token)->toMatch('/^[A-Za-z0-9_-]+\.[A-Za-z0-9_-]+$/');

    $claims = signonCheck($token, $this->key->public_key, 'demo-atelier-martin', now()->getTimestamp());

    expect($claims)->toBe([
        'instance' => 'demo-atelier-martin',
        'user' => 'support@example.test',
        'exp' => now()->getTimestamp() + 60,
        'jti' => $claims['jti'],
    ])->and($claims['jti'])->toMatch('/^[A-Za-z0-9_-]{16,64}$/');
});

it('gives a link that only works once, for this demo, for one minute', function (): void {
    $this->freezeTime();
    $token = tokenOf(app(OpenDemoDatabase::class)->handle($this->demo, $this->user));
    $publicKey = $this->key->public_key;
    $now = now()->getTimestamp();

    expect(signonCheck($token, $publicKey, 'demo-other-client', $now))->toBe('other instance')
        ->and(signonCheck($token, $publicKey, 'demo-atelier-martin', $now + 61))->toBe('expired')
        ->and(signonCheck($token, $publicKey, 'demo-atelier-martin', $now + 60))->toBeArray();

    $usedIds = [];
    signonCheck($token, $publicKey, 'demo-atelier-martin', $now, $usedIds);
    expect(signonCheck($token, $publicKey, 'demo-atelier-martin', $now, $usedIds))->toBe('token already used');

    // Another pair, or a payload changed after signing.
    $otherKey = base64_encode(sodium_crypto_sign_publickey(sodium_crypto_sign_keypair()));
    [$payload, $signature] = explode('.', $token);
    $forged = rtrim(strtr(base64_encode((string) json_encode(['instance' => 'demo-other-client', 'user' => 'x', 'exp' => $now + 60, 'jti' => str_repeat('a', 32)])), '+/', '-_'), '=');

    expect(signonCheck($token, $otherKey, 'demo-atelier-martin', $now))->toBe('bad signature')
        ->and(signonCheck("{$forged}.{$signature}", $publicKey, 'demo-other-client', $now))->toBe('bad signature');
});

it('gives a new identifier to each link', function (): void {
    $first = tokenOf(app(OpenDemoDatabase::class)->handle($this->demo, $this->user));
    $second = tokenOf(app(OpenDemoDatabase::class)->handle($this->demo, $this->user));

    expect($first)->not->toBe($second);
});

it('publishes the public key in the format signon.php reads', function (): void {
    expect($this->key->public_key)->toHaveLength(44)->toEndWith('=')
        ->and(strlen((string) base64_decode($this->key->public_key, true)))->toBe(SODIUM_CRYPTO_SIGN_PUBLICKEYBYTES);
});

it('keeps the secret key encrypted in the database', function (): void {
    $stored = DB::table('signing_keys')->where('name', SigningKey::SIGNON)->value('secret_key');

    expect($stored)->toBeString()
        ->not->toContain($this->key->secret_key)
        ->and(decrypt($stored, false))->toBe($this->key->secret_key)
        ->and($this->key->toArray())->not->toHaveKey('secret_key');
});

it('opens the database from the demo, and writes who opened it in the log', function (): void {
    Log::spy();

    $response = $this->actingAs($this->user)->get(route('demos.database', $this->demo));

    $response->assertRedirect();
    expect($response->headers->get('Location'))->toStartWith('https://db-demo-atelier-martin.demo.example.test/signon.php?token=');
    Log::shouldHaveReceived('info')->once()->with('Demo database opened', [
        'user' => 'support@example.test',
        'demo' => 'demo-atelier-martin',
    ]);
});

it('keeps the database to administrators and support', function (RoleName $role, bool $allowed): void {
    $user = User::factory()->withRole($role)->create();

    $this->actingAs($user)->get(route('demos.database', $this->demo))
        ->assertStatus($allowed ? 302 : 403);
    $this->actingAs($user)->get(route('demos.show', $this->demo))
        ->assertInertia(fn (Assert $page) => $page->where('demo.can.open_database', $allowed));
})->with([
    'administrator' => [RoleName::Administrator, true],
    'support' => [RoleName::Support, true],
    'salesperson' => [RoleName::Salesperson, false],
    'consultant' => [RoleName::Consultant, false],
]);

it('gives the permission to administrators and support only', function (): void {
    foreach (RoleName::cases() as $role) {
        expect(in_array(PermissionName::OpenDemoDatabase, $role->permissions(), true))
            ->toBe(in_array($role, [RoleName::Administrator, RoleName::Support], true));
    }
});

it('opens only a ready demo, for someone signed in', function (): void {
    $this->get(route('demos.database', $this->demo))->assertRedirect(route('login'));

    $creating = Demo::factory()->create();
    $this->actingAs($this->user)->get(route('demos.database', $creating))->assertForbidden();
});

it('says so when the key pair was not generated', function (): void {
    SigningKey::query()->delete();
    Log::spy();

    $this->actingAs($this->user)->get(route('demos.database', $this->demo))
        ->assertRedirect(route('demos.show', $this->demo))
        ->assertInertiaFlash('error', __('demos.database.no_key'));
    Log::shouldNotHaveReceived('info');
});

describe('signon:generate-key', function (): void {
    beforeEach(fn () => SigningKey::query()->delete());

    it('creates the pair and shows the public key only', function (): void {
        $this->artisan('signon:generate-key')->assertSuccessful();

        $key = SigningKey::signOn();
        expect($key)->not->toBeNull();

        $this->artisan('signon:generate-key', ['--force' => true])->assertSuccessful();
        $replaced = SigningKey::signOn();

        $this->artisan('signon:generate-key', ['--force' => true])
            ->doesntExpectOutputToContain($replaced?->secret_key ?? '')
            ->expectsOutputToContain('Paire de clés créée')
            ->assertSuccessful();
    });

    it('shows the public key it created, and never the secret key', function (): void {
        $output = new BufferedOutput;
        Artisan::call('signon:generate-key', [], $output);
        $text = $output->fetch();
        $key = SigningKey::signOn();

        expect($key)->not->toBeNull()
            ->and($text)->toContain($key->public_key)
            ->not->toContain($key->secret_key)
            // The secret key holds the public key: its first 32 bytes are the seed.
            ->not->toContain(base64_encode(substr((string) base64_decode($key->secret_key), 0, 32)));
    });

    it('refuses to replace the pair without --force', function (): void {
        $this->artisan('signon:generate-key')->assertSuccessful();
        $first = SigningKey::signOn()?->public_key;

        $this->artisan('signon:generate-key')
            ->expectsOutputToContain('existe déjà')
            ->assertFailed();
        expect(SigningKey::signOn()?->public_key)->toBe($first);

        $this->artisan('signon:generate-key', ['--force' => true])->assertSuccessful();
        expect(SigningKey::signOn()?->public_key)->not->toBe($first)
            ->and(SigningKey::query()->count())->toBe(1);
    });
});
