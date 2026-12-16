<?php

use App\Http\Integrations\GitHub\Auth\GitHubAppInstallation;
use App\Http\Integrations\GitHub\Auth\GitHubAppJwt;
use App\Http\Integrations\GitHub\Auth\GitHubAppPrivateKey;
use App\Http\Integrations\GitHub\GitHubConnector;
use App\Http\Integrations\GitHub\Requests\CreateInstallationAccessToken;
use Carbon\CarbonImmutable;
use Firebase\JWT\JWT;
use Firebase\JWT\Key;
use Illuminate\Cache\ArrayStore;
use Illuminate\Cache\Repository;
use Illuminate\Encryption\Encrypter;
use Saloon\Exceptions\Request\RequestException;
use Saloon\Http\Faking\MockClient;
use Saloon\Http\Faking\MockResponse;

/*
 * The GitHub App: its JWT, signed with a key generated for the test, and the
 * installation token it is exchanged for, against MockClient (no network).
 */

/**
 * A fresh RSA key pair, the private one written to a temporary file.
 *
 * @return array{path: string, public: string}
 */
function githubAppKey(): array
{
    $key = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
    expect($key)->not->toBeFalse();
    openssl_pkey_export($key, $pem);

    $path = sys_get_temp_dir().'/github-app-test-'.bin2hex(random_bytes(6)).'.pem';
    file_put_contents($path, $pem);

    return ['path' => $path, 'public' => openssl_pkey_get_details($key)['key']];
}

function installation(MockClient $mockClient, Repository $cache, Encrypter $encrypter, string $keyPath): GitHubAppInstallation
{
    return new GitHubAppInstallation(
        app: (new GitHubConnector(new GitHubAppJwt(6233861, new GitHubAppPrivateKey($keyPath))))->withMockClient($mockClient),
        installationId: 193282552,
        cache: $cache,
        encrypter: $encrypter,
    );
}

function tokenResponse(string $token, string $expiresAt): MockResponse
{
    return MockResponse::make(['token' => $token, 'expires_at' => $expiresAt], 201);
}

beforeEach(function () {
    CarbonImmutable::setTestNow('2026-12-16 10:00:00');
    $this->key = githubAppKey();
    $this->cache = new Repository(new ArrayStore);
    $this->encrypter = new Encrypter(random_bytes(32), 'aes-256-cbc');
});

afterEach(function () {
    CarbonImmutable::setTestNow();
    @unlink($this->key['path']);
});

it('signs a JWT for the App with RS256, issued a minute ago, valid 9 minutes', function () {
    $jwt = (new GitHubAppJwt(6233861, new GitHubAppPrivateKey($this->key['path'])))->token();

    [$header] = explode('.', $jwt);
    expect(json_decode(JWT::urlsafeB64Decode($header), true))->toBe(['typ' => 'JWT', 'alg' => 'RS256']);

    // Verified with the public key, at the moment it was issued.
    JWT::$timestamp = CarbonImmutable::now()->getTimestamp();
    $claims = (array) JWT::decode($jwt, new Key($this->key['public'], 'RS256'));
    JWT::$timestamp = null;

    $now = CarbonImmutable::now()->getTimestamp();
    expect($claims)->toBe(['iss' => '6233861', 'iat' => $now - 60, 'exp' => $now + 540])
        ->and($claims['exp'] - $claims['iat'])->toBeLessThanOrEqual(600);
});

it('exchanges the JWT for an installation token', function () {
    $mockClient = new MockClient([
        CreateInstallationAccessToken::class => tokenResponse('ghs_first', '2026-12-16T11:00:00Z'),
    ]);

    $token = installation($mockClient, $this->cache, $this->encrypter, $this->key['path'])->token();

    expect($token)->toBe('ghs_first');

    $mockClient->assertSent(function (CreateInstallationAccessToken $request, $response): bool {
        $pending = $response->getPendingRequest();
        $authorization = (string) $pending->headers()->get('Authorization');
        $jwt = substr($authorization, strlen('Bearer '));

        JWT::$timestamp = CarbonImmutable::now()->getTimestamp();
        $claims = (array) JWT::decode($jwt, new Key($this->key['public'], 'RS256'));
        JWT::$timestamp = null;

        return $pending->getUrl() === 'https://api.github.com/app/installations/193282552/access_tokens'
            && $pending->getMethod()->value === 'POST'
            && str_starts_with($authorization, 'Bearer ')
            && $claims['iss'] === '6233861';
    });
});

it('keeps the token in the cache, encrypted, until 5 minutes before it expires', function () {
    $mockClient = new MockClient([
        CreateInstallationAccessToken::class => tokenResponse('ghs_first', '2026-12-16T11:00:00Z'),
    ]);
    $installation = installation($mockClient, $this->cache, $this->encrypter, $this->key['path']);

    $installation->token();
    expect($installation->token())->toBe('ghs_first');
    $mockClient->assertSentCount(1);

    $stored = $this->cache->get($installation->cacheKey());
    expect($stored)->toBeString()->not->toContain('ghs_first')
        ->and($this->encrypter->decryptString($stored))->toBe('ghs_first');

    // 10:54:59: still kept. 10:55:00: gone, a new token is asked for.
    CarbonImmutable::setTestNow('2026-12-16 10:54:59');
    expect($this->cache->has($installation->cacheKey()))->toBeTrue();

    CarbonImmutable::setTestNow('2026-12-16 10:55:00');
    $mockClient->addResponse(tokenResponse('ghs_second', '2026-12-16T11:55:00Z'), CreateInstallationAccessToken::class);
    expect($this->cache->has($installation->cacheKey()))->toBeFalse()
        ->and($installation->token())->toBe('ghs_second');
    $mockClient->assertSentCount(2);
});

it('asks for a new token when the cached one was encrypted with another key', function () {
    $mockClient = new MockClient([
        CreateInstallationAccessToken::class => tokenResponse('ghs_new', '2026-12-16T11:00:00Z'),
    ]);
    $installation = installation($mockClient, $this->cache, $this->encrypter, $this->key['path']);
    $other = new Encrypter(random_bytes(32), 'aes-256-cbc');
    $this->cache->put($installation->cacheKey(), $other->encryptString('ghs_old'), 3600);

    expect($installation->token())->toBe('ghs_new');
});

it('throws when GitHub refuses the JWT', function () {
    $mockClient = new MockClient([
        CreateInstallationAccessToken::class => MockResponse::make(['message' => 'A JSON web token could not be decoded'], 401),
    ]);

    installation($mockClient, $this->cache, $this->encrypter, $this->key['path'])->token();
})->throws(RequestException::class);

it('says where the missing key was expected', function () {
    (new GitHubAppJwt(6233861, new GitHubAppPrivateKey('/nowhere/github-app.pem')))->token();
})->throws(RuntimeException::class, 'The GitHub App private key was not found at /nowhere/github-app.pem');

it('says when the key file is not a private key', function () {
    file_put_contents($this->key['path'], 'not a key');

    (new GitHubAppJwt(6233861, new GitHubAppPrivateKey($this->key['path'])))->token();
})->throws(RuntimeException::class, 'is not a valid private key');

it('never puts the key in its error messages', function () {
    $pem = "-----BEGIN PRIVATE KEY-----\nbroken-secret-material\n-----END PRIVATE KEY-----\n";
    file_put_contents($this->key['path'], $pem);

    try {
        (new GitHubAppJwt(6233861, new GitHubAppPrivateKey($this->key['path'])))->token();
    } catch (RuntimeException $exception) {
        expect($exception->getMessage())->not->toContain('broken-secret-material');

        return;
    }

    $this->fail('No exception thrown.');
});

it('refuses to sign without an App id', function () {
    (new GitHubAppJwt(0, new GitHubAppPrivateKey($this->key['path'])))->token();
})->throws(RuntimeException::class, 'GITHUB_APP_ID');

it('refuses to ask for a token without an installation id', function () {
    (new GitHubAppInstallation(
        app: new GitHubConnector(new GitHubAppJwt(6233861, new GitHubAppPrivateKey($this->key['path']))),
        installationId: 0,
        cache: $this->cache,
        encrypter: $this->encrypter,
    ))->token();
})->throws(RuntimeException::class, 'GITHUB_APP_INSTALLATION_ID');
