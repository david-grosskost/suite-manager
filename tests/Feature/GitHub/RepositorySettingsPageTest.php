<?php

use App\Http\Integrations\GitHub\Auth\GitHubCredentials;
use App\Http\Integrations\GitHub\Requests\CreateRepositoryVariable;
use App\Http\Integrations\GitHub\Requests\GetRepositoryPublicKey;
use App\Http\Integrations\GitHub\Requests\GetRepositorySecret;
use App\Http\Integrations\GitHub\Requests\GetRepositoryVariable;
use App\Http\Integrations\GitHub\Requests\ListInstallationRepositories;
use App\Http\Integrations\GitHub\Requests\PutRepositorySecret;
use App\Http\Integrations\GitHub\Requests\UpdateRepositoryVariable;
use App\Jobs\SyncRepositorySettingsInBackground;
use App\Models\User;
use App\Support\GitHub\RepositorySyncReport;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Queue;
use Inertia\Testing\AssertableInertia as Assert;
use Saloon\Http\Faking\MockClient;
use Saloon\Http\Faking\MockResponse;
use Tests\Fakes\FakeGitHubCredentials;

/*
 * The « Dépôts GitHub » page, its synchronisation button and the command, with
 * GitHub faked (MockClient) and a key generated for the test.
 */

beforeEach(function (): void {
    $this->app->instance(GitHubCredentials::class, new FakeGitHubCredentials);

    $key = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
    openssl_pkey_export($key, $pem);
    $this->keyPath = sys_get_temp_dir().'/github-app-page-test-'.bin2hex(random_bytes(6)).'.pem';
    file_put_contents($this->keyPath, $pem);

    config([
        'services.github.app.client_id' => 'Iv23-test-client-id',
        'services.github.app.private_key_path' => $this->keyPath,
    ]);

    $this->admin = User::factory()->administrator()->create();
});

afterEach(function (): void {
    MockClient::destroyGlobal();
    @unlink($this->keyPath);
});

/**
 * GitHub with suitecrm-core (variable up to date, secret written) and
 * suitecrm-client-acme (nothing yet).
 */
function fakeRepositories(): MockClient
{
    $keyPair = sodium_crypto_box_keypair();

    return MockClient::global([
        ListInstallationRepositories::class => MockResponse::make([
            'total_count' => 3,
            'repositories' => [
                ['name' => 'suitecrm-core', 'archived' => false, 'owner' => ['login' => 'example'], 'html_url' => 'https://github.com/example/suitecrm-core'],
                ['name' => 'suitecrm-client-acme', 'archived' => false, 'owner' => ['login' => 'example'], 'html_url' => 'https://github.com/example/suitecrm-client-acme'],
                ['name' => 'server', 'archived' => false, 'owner' => ['login' => 'example'], 'html_url' => 'https://github.com/example/server'],
            ],
        ]),
        GetRepositoryVariable::class => fn ($request): MockResponse => str_contains($request->getUrl(), 'suitecrm-core')
            ? MockResponse::make(['name' => 'SUITE_MANAGER_APP_CLIENT_ID', 'value' => 'Iv23-test-client-id'])
            : MockResponse::make(['message' => 'Not Found'], 404),
        GetRepositorySecret::class => fn ($request): MockResponse => str_contains($request->getUrl(), 'suitecrm-core')
            ? MockResponse::make(['name' => 'SUITE_MANAGER_APP_PRIVATE_KEY', 'created_at' => '2026-12-16T09:00:00Z', 'updated_at' => '2026-12-16T10:00:00Z'])
            : MockResponse::make(['message' => 'Not Found'], 404),
        CreateRepositoryVariable::class => MockResponse::make([], 201),
        UpdateRepositoryVariable::class => MockResponse::make([], 204),
        GetRepositoryPublicKey::class => MockResponse::make(['key_id' => 'k1', 'key' => base64_encode(sodium_crypto_box_publickey($keyPair))]),
        PutRepositorySecret::class => MockResponse::make([], 201),
    ]);
}

describe('access', function (): void {
    it('is kept to administrators', function (): void {
        Queue::fake();
        $salesperson = User::factory()->salesperson()->create();

        $this->actingAs($salesperson)->get(route('repositories.index'))->assertForbidden();
        $this->actingAs($salesperson)->post(route('repositories.sync'))->assertForbidden();

        Queue::assertNothingPushed();
    });

    it('sends guests to the sign-in page', function (): void {
        $this->get(route('repositories.index'))->assertRedirect(route('login'));
    });

    it('shows the menu entry to administrators only', function (): void {
        $this->actingAs($this->admin)->get(route('home'))
            ->assertInertia(fn (Assert $page) => $page->where('auth.can.manage_repositories', true));

        $this->actingAs(User::factory()->salesperson()->create())->get(route('home'))
            ->assertInertia(fn (Assert $page) => $page->where('auth.can.manage_repositories', false));
    });
});

it('shows the repositories and the state of their settings', function (): void {
    fakeRepositories();

    $this->actingAs($this->admin)->get(route('repositories.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Repositories/Index')
            ->where('variable', 'SUITE_MANAGER_APP_CLIENT_ID')
            ->where('secret', 'SUITE_MANAGER_APP_PRIVATE_KEY')
            ->where('lastSync', null)
            ->missing('repositories')
            ->loadDeferredProps(fn (Assert $reload) => $reload
                ->where('repositories.error', null)
                ->has('repositories.items', 2)
                ->where('repositories.items.0.name', 'suitecrm-client-acme')
                ->where('repositories.items.0.variable', ['present' => false, 'up_to_date' => false])
                ->where('repositories.items.0.secret', ['present' => false, 'updated_at' => null])
                ->where('repositories.items.1.name', 'suitecrm-core')
                ->where('repositories.items.1.variable', ['present' => true, 'up_to_date' => true])
                ->where('repositories.items.1.secret.updated_at', '2026-12-16T10:00:00+00:00')));
});

it('says when GitHub cannot be read', function (): void {
    MockClient::global([
        ListInstallationRepositories::class => MockResponse::make(['message' => 'Bad credentials'], 401),
    ]);

    $this->actingAs($this->admin)->get(route('repositories.index'))
        ->assertInertia(fn (Assert $page) => $page->loadDeferredProps(fn (Assert $reload) => $reload
            ->where('repositories.items', [])
            ->where('repositories.error', 'Impossible de lire les dépôts : GitHub a répondu 401 : Bad credentials')));
});

it('queues a synchronisation and shows its result', function (): void {
    Queue::fake();

    $this->actingAs($this->admin)->post(route('repositories.sync'))
        ->assertRedirect(route('repositories.index'));

    Queue::assertPushed(SyncRepositorySettingsInBackground::class);
    expect(app(RepositorySyncReport::class)->isRunning())->toBeTrue();

    // The worker runs it.
    fakeRepositories();
    app()->call([new SyncRepositorySettingsInBackground, 'handle']);

    $this->actingAs($this->admin)->get(route('repositories.index'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('lastSync.status', 'done')
            ->where('lastSync.running', false)
            ->where('lastSync.failures', 0)
            ->where('lastSync.results.0', ['repository' => 'suitecrm-client-acme', 'variable' => 'Créée', 'secret' => 'Réécrit', 'signon_key' => 'Pas encore de paire', 'error' => null])
            ->where('lastSync.results.1', ['repository' => 'suitecrm-core', 'variable' => 'Déjà à jour', 'secret' => 'Réécrit', 'signon_key' => 'Pas encore de paire', 'error' => null]));
});

it('does not queue a second synchronisation while one runs', function (): void {
    Queue::fake();
    app(RepositorySyncReport::class)->start();

    $this->actingAs($this->admin)->post(route('repositories.sync'))
        ->assertRedirect(route('repositories.index'));

    Queue::assertNothingPushed();
});

it('records why a synchronisation stopped', function (): void {
    config(['services.github.app.private_key_path' => '/nowhere/github-app.pem']);
    $job = new SyncRepositorySettingsInBackground;

    try {
        app()->call([$job, 'handle']);
    } catch (RuntimeException $exception) {
        $job->failed($exception);
    }

    expect(app(RepositorySyncReport::class)->last())
        ->status->toBe('failed')
        ->error->toContain('was not found at /nowhere/github-app.pem');
});

describe('command', function (): void {
    it('lists what a dry run would do and writes nothing', function (): void {
        $mockClient = fakeRepositories();

        $this->artisan('github:sync-repository-settings', ['--dry-run' => true])
            ->expectsTable(['Dépôt', 'Client ID de l’App', 'Clé de l’App', 'Clé publique phpMyAdmin', 'Résultat'], [
                ['suitecrm-client-acme', 'À créer', 'À réécrire', 'Pas encore de paire', 'Simulation'],
                ['suitecrm-core', 'Déjà à jour', 'À réécrire', 'Pas encore de paire', 'Simulation'],
            ])
            ->expectsOutputToContain('Rien n’a été écrit')
            ->doesntExpectOutputToContain('PRIVATE KEY')
            ->assertSuccessful();

        $mockClient->assertNotSent(CreateRepositoryVariable::class);
        $mockClient->assertNotSent(UpdateRepositoryVariable::class);
        $mockClient->assertNotSent(PutRepositorySecret::class);
        expect(app(RepositorySyncReport::class)->last())->toBeNull();
    });

    it('sets the settings and records the result for the page', function (): void {
        $mockClient = fakeRepositories();

        $this->artisan('github:sync-repository-settings')
            ->expectsOutputToContain('2 dépôt(s) traités, 0 en erreur.')
            ->doesntExpectOutputToContain('PRIVATE KEY')
            ->assertSuccessful();

        $mockClient->assertSentCount(1, CreateRepositoryVariable::class);
        $mockClient->assertSentCount(2, PutRepositorySecret::class);
        expect(app(RepositorySyncReport::class)->last())->status->toBe('done');
    });

    it('fails when a repository fails', function (): void {
        fakeRepositories();
        MockClient::global()->addResponses([
            PutRepositorySecret::class => MockResponse::make(['message' => 'Resource not accessible by integration'], 403),
        ]);

        $this->artisan('github:sync-repository-settings')
            ->expectsOutputToContain('GitHub a répondu 403')
            ->assertFailed();
    });

    it('runs every day in production', function (): void {
        $events = array_filter(
            app(Schedule::class)->events(),
            fn (Event $event): bool => str_contains((string) $event->command, 'github:sync-repository-settings'),
        );

        expect($events)->toHaveCount(1);
        $event = array_values($events)[0];
        expect($event->expression)->toBe('17 5 * * *')
            ->and($event->environments)->toBe(['production']);
    });
});
