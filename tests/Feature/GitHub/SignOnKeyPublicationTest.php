<?php

use App\Actions\GitHub\ListPlatformRepositories;
use App\Actions\GitHub\SyncRepositorySettings;
use App\Actions\SignOn\GenerateSignOnKey;
use App\Enums\SettingChange;
use App\Http\Integrations\GitHub\Auth\GitHubAppPrivateKey;
use App\Http\Integrations\GitHub\Auth\GitHubCredentials;
use App\Http\Integrations\GitHub\GitHubConnector;
use App\Http\Integrations\GitHub\Requests\CreateRepositoryVariable;
use App\Http\Integrations\GitHub\Requests\GetRepositoryPublicKey;
use App\Http\Integrations\GitHub\Requests\GetRepositoryVariable;
use App\Http\Integrations\GitHub\Requests\ListInstallationRepositories;
use App\Http\Integrations\GitHub\Requests\PutRepositorySecret;
use App\Http\Integrations\GitHub\Requests\UpdateRepositoryVariable;
use App\Models\SigningKey;
use App\Support\GitHub\RepositorySettingsWriter;
use Saloon\Http\Faking\MockClient;
use Saloon\Http\Faking\MockResponse;
use Saloon\Http\PendingRequest;
use Tests\Fakes\FakeGitHubCredentials;

/*
 * The synchronisation of the repositories' settings also publishes the public
 * key of the phpMyAdmin links (SUITE_MANAGER_PUBLIC_KEY), which deploy.yml
 * writes into each instance. Against MockClient (no network).
 */

const SIGNON_CLIENT_ID = 'Iv23-signon-test';

/**
 * GitHub with suitecrm-core, whose SUITE_MANAGER_PUBLIC_KEY is $current (null: none).
 *
 * @return array<class-string, MockResponse|Closure>
 */
function signOnRepositoryResponses(?string $current): array
{
    $secretsKeyPair = sodium_crypto_box_keypair();

    return [
        ListInstallationRepositories::class => MockResponse::make([
            'total_count' => 1,
            'repositories' => [['name' => 'suitecrm-core', 'archived' => false, 'owner' => ['login' => 'example'], 'html_url' => 'https://github.com/example/suitecrm-core']],
        ]),
        GetRepositoryVariable::class => function (PendingRequest $request) use ($current): MockResponse {
            if (str_ends_with($request->getUrl(), '/'.SyncRepositorySettings::VARIABLE)) {
                return MockResponse::make(['name' => SyncRepositorySettings::VARIABLE, 'value' => SIGNON_CLIENT_ID]);
            }

            return $current === null
                ? MockResponse::make(['message' => 'Not Found'], 404)
                : MockResponse::make(['name' => SyncRepositorySettings::SIGNON_VARIABLE, 'value' => $current]);
        },
        CreateRepositoryVariable::class => MockResponse::make([], 201),
        UpdateRepositoryVariable::class => MockResponse::make([], 204),
        GetRepositoryPublicKey::class => MockResponse::make(['key_id' => 'key-1', 'key' => base64_encode(sodium_crypto_box_publickey($secretsKeyPair))]),
        PutRepositorySecret::class => MockResponse::make([], 201),
    ];
}

/**
 * An RSA key written to a temporary file, as the App's key.
 */
function signOnTestAppKey(): string
{
    $key = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
    openssl_pkey_export($key, $pem);
    $path = sys_get_temp_dir().'/github-app-signon-test-'.bin2hex(random_bytes(6)).'.pem';
    file_put_contents($path, $pem);

    return $path;
}

function signOnSync(MockClient $mockClient, string $keyPath): SyncRepositorySettings
{
    $github = (new GitHubConnector(new FakeGitHubCredentials))->withMockClient($mockClient);

    return new SyncRepositorySettings(new RepositorySettingsWriter($github), new ListPlatformRepositories($github), new GitHubAppPrivateKey($keyPath), SIGNON_CLIENT_ID);
}

/**
 * Whether a request wrote SUITE_MANAGER_PUBLIC_KEY with this value.
 */
function wroteSignOnKey(PendingRequest $request, string $value): bool
{
    $body = $request->body()?->all();

    return ($body['value'] ?? null) === $value
        && (($body['name'] ?? null) === SyncRepositorySettings::SIGNON_VARIABLE || str_ends_with($request->getUrl(), '/'.SyncRepositorySettings::SIGNON_VARIABLE));
}

beforeEach(function (): void {
    $this->appKeyPath = signOnTestAppKey();
});

afterEach(fn () => @unlink($this->appKeyPath));

it('creates the variable with the public key', function (): void {
    $key = app(GenerateSignOnKey::class)->handle();
    $mockClient = new MockClient(signOnRepositoryResponses(null));

    [$result] = signOnSync($mockClient, $this->appKeyPath)->handle();

    expect($result->signOnKey)->toBe(SettingChange::Created)
        ->and($result->signOnKeyMissing)->toBeFalse();
    $mockClient->assertSent(fn (CreateRepositoryVariable $request, $response): bool => wroteSignOnKey($response->getPendingRequest(), $key->public_key));
});

it('updates the variable when it differs, and leaves it when it is the same', function (): void {
    $key = app(GenerateSignOnKey::class)->handle();

    $outdated = new MockClient(signOnRepositoryResponses(base64_encode(random_bytes(32))));
    expect(signOnSync($outdated, $this->appKeyPath)->handle()[0]->signOnKey)->toBe(SettingChange::Updated);
    $outdated->assertSent(fn (UpdateRepositoryVariable $request, $response): bool => wroteSignOnKey($response->getPendingRequest(), $key->public_key));

    $upToDate = new MockClient(signOnRepositoryResponses($key->public_key));
    expect(signOnSync($upToDate, $this->appKeyPath)->handle()[0]->signOnKey)->toBe(SettingChange::Unchanged);
    $upToDate->assertNotSent(UpdateRepositoryVariable::class);
    $upToDate->assertNotSent(CreateRepositoryVariable::class);
});

it('writes nothing in a dry run', function (): void {
    app(GenerateSignOnKey::class)->handle();
    $mockClient = new MockClient(signOnRepositoryResponses(null));

    expect(signOnSync($mockClient, $this->appKeyPath)->handle(dryRun: true)[0]->signOnKey)->toBe(SettingChange::Created);
    $mockClient->assertNotSent(CreateRepositoryVariable::class);
    $mockClient->assertNotSent(UpdateRepositoryVariable::class);
});

it('publishes nothing before the pair exists, and says so', function (): void {
    $mockClient = new MockClient(signOnRepositoryResponses(null));

    [$result] = signOnSync($mockClient, $this->appKeyPath)->handle();

    expect($result->signOnKey)->toBeNull()
        ->and($result->signOnKeyMissing)->toBeTrue()
        ->and($result->failed())->toBeFalse();
    $mockClient->assertNotSent(fn (GetRepositoryVariable $request, $response): bool => str_ends_with($response->getPendingRequest()->getUrl(), '/'.SyncRepositorySettings::SIGNON_VARIABLE));
});

it('says it in the command', function (bool $withKey): void {
    if ($withKey) {
        app(GenerateSignOnKey::class)->handle();
    }
    config(['services.github.app.client_id' => SIGNON_CLIENT_ID, 'services.github.app.private_key_path' => $this->appKeyPath]);
    $this->app->instance(GitHubCredentials::class, new FakeGitHubCredentials);
    MockClient::global(signOnRepositoryResponses(null));

    $command = $this->artisan('github:sync-repository-settings', ['--dry-run' => true])
        ->expectsTable(
            ['Dépôt', 'Client ID de l’App', 'Clé de l’App', 'Clé publique phpMyAdmin', 'Résultat'],
            [['suitecrm-core', 'Déjà à jour', 'À réécrire', $withKey ? 'À créer' : 'Pas encore de paire', 'Simulation']],
        );

    $withKey
        ? $command->doesntExpectOutputToContain('signon:generate-key')
        : $command->expectsOutputToContain('signon:generate-key');
    $command->assertSuccessful()->run();

    MockClient::destroyGlobal();
    expect(SigningKey::query()->count())->toBe($withKey ? 1 : 0);
})->with(['with the pair' => [true], 'without the pair' => [false]]);
