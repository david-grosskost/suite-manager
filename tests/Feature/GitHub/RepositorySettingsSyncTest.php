<?php

use App\Actions\GitHub\ListPlatformRepositories;
use App\Actions\GitHub\SyncRepositorySettings;
use App\Enums\SettingChange;
use App\Http\Integrations\GitHub\Auth\GitHubAppPrivateKey;
use App\Http\Integrations\GitHub\GitHubConnector;
use App\Http\Integrations\GitHub\Requests\CreateRepositoryVariable;
use App\Http\Integrations\GitHub\Requests\GetRepositoryPublicKey;
use App\Http\Integrations\GitHub\Requests\GetRepositoryVariable;
use App\Http\Integrations\GitHub\Requests\ListInstallationRepositories;
use App\Http\Integrations\GitHub\Requests\PutRepositorySecret;
use App\Http\Integrations\GitHub\Requests\UpdateRepositoryVariable;
use App\Support\GitHub\RepositorySettingsWriter;
use Saloon\Http\Faking\MockClient;
use Saloon\Http\Faking\MockResponse;
use Saloon\Http\PendingRequest;
use Tests\Fakes\FakeGitHubCredentials;

/*
 * The synchronisation of the GitHub App's settings in the SuiteCRM
 * repositories, against MockClient (no network). The App key and the
 * repositories' keys are generated for the test.
 */

const TEST_CLIENT_ID = 'Iv23-test-client-id';

/**
 * An RSA private key written to a temporary file, as the App's key.
 */
function temporaryAppKey(): string
{
    $key = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
    openssl_pkey_export($key, $pem);

    $path = sys_get_temp_dir().'/github-app-sync-test-'.bin2hex(random_bytes(6)).'.pem';
    file_put_contents($path, $pem);

    return $path;
}

/**
 * The installation's repositories as GitHub lists them.
 *
 * @param  list<array{0: string, 1?: bool}>  $repositories  name, archived
 */
function installationPage(array $repositories, int $total): MockResponse
{
    return MockResponse::make([
        'total_count' => $total,
        'repositories' => array_map(fn (array $repository): array => [
            'name' => $repository[0],
            'archived' => $repository[1] ?? false,
            'owner' => ['login' => 'example'],
            'html_url' => "https://github.com/example/{$repository[0]}",
        ], $repositories),
    ]);
}

/**
 * The name of the repository a request is about.
 */
function repositoryOf(PendingRequest $request): string
{
    preg_match('#/repos/example/([^/]+)/#', $request->getUrl(), $matches);

    return $matches[1] ?? '';
}

/**
 * GitHub with the given repositories, each with its Client ID variable
 * (null: none) and its own secrets key pair.
 *
 * @param  array<string, string|null>  $variables  repository => current value
 * @param  array<string, MockResponse>  $failures  repository => answer to the variable read
 */
function gitHubRepositories(array $variables, array $failures = []): MockClient
{
    $keyPairs = [];
    foreach (array_keys($variables) as $name) {
        $keyPairs[$name] = sodium_crypto_box_keypair();
    }
    test()->keyPairs = $keyPairs;

    return new MockClient([
        ListInstallationRepositories::class => installationPage(array_map(fn (string $name): array => [$name], array_keys($variables)), count($variables)),
        GetRepositoryVariable::class => function (PendingRequest $request) use ($variables, $failures): MockResponse {
            $name = repositoryOf($request);

            return $failures[$name]
                ?? ($variables[$name] === null
                    ? MockResponse::make(['message' => 'Not Found'], 404)
                    : MockResponse::make(['name' => SyncRepositorySettings::VARIABLE, 'value' => $variables[$name]]));
        },
        CreateRepositoryVariable::class => MockResponse::make([], 201),
        UpdateRepositoryVariable::class => MockResponse::make([], 204),
        GetRepositoryPublicKey::class => fn (PendingRequest $request): MockResponse => MockResponse::make([
            'key_id' => 'key-'.repositoryOf($request),
            'key' => base64_encode(sodium_crypto_box_publickey($keyPairs[repositoryOf($request)])),
        ]),
        PutRepositorySecret::class => MockResponse::make([], 201),
    ]);
}

function syncSettings(MockClient $mockClient, string $keyPath, ?string $clientId = TEST_CLIENT_ID): SyncRepositorySettings
{
    $github = (new GitHubConnector(new FakeGitHubCredentials))->withMockClient($mockClient);

    return new SyncRepositorySettings(new RepositorySettingsWriter($github), new ListPlatformRepositories($github), new GitHubAppPrivateKey($keyPath), $clientId);
}

beforeEach(function (): void {
    $this->keyPath = temporaryAppKey();
});

afterEach(fn () => @unlink($this->keyPath));

it('adds the suite-manager\'s repository for its settings, and only for them', function (): void {
    $mockClient = new MockClient([
        ListInstallationRepositories::class => installationPage([['suitecrm-core'], ['suite-manager'], ['suite-manager-assets'], ['ludogeek']], 4),
    ]);
    $github = (new GitHubConnector(new FakeGitHubCredentials))->withMockClient($mockClient);
    $names = fn (array $repositories): array => array_map(fn ($repository): string => $repository->repository->name, $repositories);

    expect($names((new ListPlatformRepositories($github))->handle()))->toBe(['suitecrm-core'])
        ->and($names((new ListPlatformRepositories($github))->handle(withSuiteManager: true)))->toBe(['suite-manager', 'suitecrm-core']);

    $mockClient = gitHubRepositories(['suitecrm-core' => null, 'suite-manager' => null]);

    expect(array_map(fn ($result): string => $result->repository, syncSettings($mockClient, $this->keyPath)->handle()))
        ->toBe(['suite-manager', 'suitecrm-core']);
    $mockClient->assertSent(fn (PutRepositorySecret $request, $response): bool => str_contains($response->getPendingRequest()->getUrl(), '/repos/example/suite-manager/actions/secrets/'));
});

it('lists every page of the installation and keeps the SuiteCRM repositories', function (): void {
    $mockClient = new MockClient([
        ListInstallationRepositories::class => fn (PendingRequest $request): MockResponse => $request->query()->get('page') === 1
            ? installationPage([['suitecrm-core'], ['ludogeek']], 4)
            : installationPage([['suitecrm-client-acme'], ['suitecrm-old', true]], 4),
    ]);
    $github = (new GitHubConnector(new FakeGitHubCredentials))->withMockClient($mockClient);

    $repositories = (new ListPlatformRepositories($github))->handle();

    expect(array_map(fn ($repository): string => $repository->repository->name, $repositories))
        ->toBe(['suitecrm-client-acme', 'suitecrm-core']);
    $mockClient->assertSentCount(2, ListInstallationRepositories::class);
    $mockClient->assertSent(fn (ListInstallationRepositories $request, $response): bool => $response->getPendingRequest()->getUrl() === 'https://api.github.com/installation/repositories'
        && $response->getPendingRequest()->query()->get('per_page') === 100);
});

it('creates a missing variable, updates a different one and leaves an identical one', function (): void {
    $mockClient = gitHubRepositories([
        'suitecrm-core' => null,
        'suitecrm-client-acme' => 'Iv-old',
        'suitecrm-ext-upstream-fixes' => TEST_CLIENT_ID,
    ]);

    $results = syncSettings($mockClient, $this->keyPath)->handle();

    expect(array_map(fn ($result): array => [$result->repository, $result->variable, $result->error], $results))->toBe([
        ['suitecrm-client-acme', SettingChange::Updated, null],
        ['suitecrm-core', SettingChange::Created, null],
        ['suitecrm-ext-upstream-fixes', SettingChange::Unchanged, null],
    ]);

    $mockClient->assertSentCount(1, CreateRepositoryVariable::class);
    $mockClient->assertSent(fn (CreateRepositoryVariable $request, $response): bool => $response->getPendingRequest()->getUrl() === 'https://api.github.com/repos/example/suitecrm-core/actions/variables'
        && $response->getPendingRequest()->body()?->all() === ['name' => 'SUITE_MANAGER_APP_CLIENT_ID', 'value' => TEST_CLIENT_ID]);
    $mockClient->assertSentCount(1, UpdateRepositoryVariable::class);
    $mockClient->assertSent(fn (UpdateRepositoryVariable $request, $response): bool => $response->getPendingRequest()->getUrl() === 'https://api.github.com/repos/example/suitecrm-client-acme/actions/variables/SUITE_MANAGER_APP_CLIENT_ID'
        && $response->getPendingRequest()->getMethod()->value === 'PATCH'
        && $response->getPendingRequest()->body()?->all() === ['name' => 'SUITE_MANAGER_APP_CLIENT_ID', 'value' => TEST_CLIENT_ID]);
});

it('writes the key as a secret that only the repository can open', function (): void {
    $mockClient = gitHubRepositories(['suitecrm-core' => TEST_CLIENT_ID, 'suitecrm-client-acme' => TEST_CLIENT_ID]);

    $results = syncSettings($mockClient, $this->keyPath)->handle();

    expect(array_map(fn ($result): ?SettingChange => $result->secret, $results))->toBe([SettingChange::Written, SettingChange::Written]);
    $mockClient->assertSentCount(2, PutRepositorySecret::class);

    $pem = file_get_contents($this->keyPath);
    foreach (['suitecrm-core', 'suitecrm-client-acme'] as $name) {
        $mockClient->assertSent(function (PutRepositorySecret $request, $response) use ($name, $pem): bool {
            $pending = $response->getPendingRequest();
            if ($pending->getUrl() !== "https://api.github.com/repos/example/{$name}/actions/secrets/SUITE_MANAGER_APP_PRIVATE_KEY") {
                return false;
            }

            $body = $pending->body()?->all();
            $opened = sodium_crypto_box_seal_open(base64_decode($body['encrypted_value'], true), $this->keyPairs[$name]);

            return $pending->getMethod()->value === 'PUT'
                && $body['key_id'] === "key-{$name}"
                && $opened === $pem
                && ! str_contains((string) $pending->body(), 'PRIVATE KEY');
        });
    }
});

it('goes on with the other repositories when one fails, and says why', function (): void {
    $mockClient = gitHubRepositories(
        ['suitecrm-core' => null, 'suitecrm-client-acme' => null],
        ['suitecrm-client-acme' => MockResponse::make(['message' => 'Resource not accessible by integration'], 403)],
    );

    [$acme, $core] = syncSettings($mockClient, $this->keyPath)->handle();

    expect($acme->failed())->toBeTrue()
        ->and($acme->error)->toBe('GitHub a répondu 403 : Resource not accessible by integration')
        ->and($core->failed())->toBeFalse()
        ->and($core->variable)->toBe(SettingChange::Created)
        ->and($core->secret)->toBe(SettingChange::Written);
    $mockClient->assertSentCount(1, PutRepositorySecret::class);
});

it('reads but writes nothing in a dry run', function (): void {
    $mockClient = gitHubRepositories(['suitecrm-core' => null, 'suitecrm-client-acme' => 'Iv-old', 'suitecrm-ext-a' => TEST_CLIENT_ID]);

    $results = syncSettings($mockClient, $this->keyPath)->handle(dryRun: true);

    expect(array_map(fn ($result): array => [$result->dryRun, $result->variable, $result->secret], $results))->toBe([
        [true, SettingChange::Updated, SettingChange::Written],
        [true, SettingChange::Created, SettingChange::Written],
        [true, SettingChange::Unchanged, SettingChange::Written],
    ]);
    $mockClient->assertNotSent(CreateRepositoryVariable::class);
    $mockClient->assertNotSent(UpdateRepositoryVariable::class);
    $mockClient->assertNotSent(GetRepositoryPublicKey::class);
    $mockClient->assertNotSent(PutRepositorySecret::class);
});

it('refuses to start without the App Client ID', function (): void {
    syncSettings(new MockClient([]), $this->keyPath, clientId: null)->handle();
})->throws(RuntimeException::class, 'GITHUB_APP_CLIENT_ID');

it('refuses to start without a readable key, before any request', function (): void {
    $mockClient = new MockClient([]);

    expect(fn () => syncSettings($mockClient, '/nowhere/github-app.pem')->handle(dryRun: true))
        ->toThrow(RuntimeException::class, 'was not found at /nowhere/github-app.pem');
    $mockClient->assertNothingSent();
});
