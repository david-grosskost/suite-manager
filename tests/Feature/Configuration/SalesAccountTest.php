<?php

use App\Enums\PermissionName;
use App\Enums\RoleName;
use App\Http\Integrations\GitHub\Auth\GitHubCredentials;
use App\Http\Integrations\GitHub\Requests\CreateRepositoryVariable;
use App\Http\Integrations\GitHub\Requests\GetRepositoryPublicKey;
use App\Http\Integrations\GitHub\Requests\GetRepositorySecret;
use App\Http\Integrations\GitHub\Requests\GetRepositoryVariable;
use App\Http\Integrations\GitHub\Requests\PutRepositorySecret;
use App\Http\Integrations\GitHub\Requests\UpdateRepositoryVariable;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Inertia\Testing\AssertableInertia as Assert;
use Saloon\Http\Faking\MockClient;
use Saloon\Http\Faking\MockResponse;
use Saloon\Http\PendingRequest;
use Tests\Fakes\FakeGitHubCredentials;

/*
 * Projets › Configuration › « Compte commercial des démos »: the variables
 * SALES_* and the secret SALES_PASSWORD_HASH of the demos' repository, with
 * GitHub faked (MockClient): the real ones are never touched here.
 */

beforeEach(function (): void {
    $this->app->instance(GitHubCredentials::class, new FakeGitHubCredentials);
    config(['services.github.owner' => 'example', 'demos.repository' => 'suitecrm-core']);

    // What GitHub holds: variables by name, and whether the secret is set.
    $this->variables = [];
    $this->secretSet = false;
    // A request class GitHub refuses (403), with the variable it concerns.
    $this->refuse = null;
    $this->box = sodium_crypto_box_keypair();

    $this->mock = MockClient::global([
        GetRepositoryVariable::class => fn (PendingRequest $request): MockResponse => isset($this->variables[basename($request->getUrl())])
            ? MockResponse::make(['name' => basename($request->getUrl()), 'value' => $this->variables[basename($request->getUrl())]])
            : MockResponse::make(['message' => 'Not Found'], 404),
        GetRepositorySecret::class => fn (): MockResponse => $this->secretSet
            ? MockResponse::make(['name' => 'SALES_PASSWORD_HASH', 'created_at' => '2026-12-01T09:00:00Z', 'updated_at' => '2026-12-01T09:00:00Z'])
            : MockResponse::make(['message' => 'Not Found'], 404),
        GetRepositoryPublicKey::class => fn (): MockResponse => MockResponse::make(['key_id' => 'repo-key', 'key' => base64_encode(sodium_crypto_box_publickey($this->box))]),
        PutRepositorySecret::class => fn (): MockResponse => refusedOr(PutRepositorySecret::class, 'SALES_PASSWORD_HASH', MockResponse::make([], 201)),
        CreateRepositoryVariable::class => fn (PendingRequest $request): MockResponse => refusedOr(CreateRepositoryVariable::class, $request->body()?->get('name'), MockResponse::make([], 201)),
        UpdateRepositoryVariable::class => fn (PendingRequest $request): MockResponse => refusedOr(UpdateRepositoryVariable::class, basename($request->getUrl()), MockResponse::make([], 204)),
    ]);

    $this->admin = User::factory()->administrator()->create();
});

afterEach(function (): void {
    MockClient::destroyGlobal();
});

/**
 * GitHub's answer to a write, or a 403 when the test refuses it.
 */
function refusedOr(string $class, mixed $name, MockResponse $response): MockResponse
{
    $refuse = test()->refuse;

    return $refuse !== null && $refuse[0] === $class && $refuse[1] === $name
        ? MockResponse::make(['message' => 'Resource not accessible by integration'], 403)
        : $response;
}

/**
 * The requests of one class sent to GitHub: their address and body.
 *
 * @return list<array{url: string, body: array<string, mixed>}>
 */
function salesAccountRequests(MockClient $gitHub, string $class): array
{
    $sent = [];

    foreach ($gitHub->getRecordedResponses() as $response) {
        $pending = $response->getPendingRequest();

        if ($pending->getRequest() instanceof $class) {
            $body = $pending->body()?->all();
            $sent[] = ['url' => $pending->getUrl(), 'body' => is_array($body) ? $body : []];
        }
    }

    return $sent;
}

/**
 * A password typed in the form, made at run time (no literal password in the
 * repository: the secret scanner refuses them).
 */
function typedPassword(): string
{
    return 'Demo'.bin2hex(random_bytes(6)).'7';
}

describe('reading', function (): void {
    it('shows empty fields and no password when nothing is set yet', function (): void {
        $this->actingAs($this->admin)->get(route('sales-account.edit'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('SalesAccount/Edit')
                ->where('account', ['first_name' => null, 'last_name' => null, 'email' => null, 'password_set' => false])
                ->where('loadError', null));
    });

    it('shows the values set in the repository of the demos, the password only as set', function (): void {
        $this->variables = ['SALES_FIRST_NAME' => 'Camille', 'SALES_LAST_NAME' => 'Martin', 'SALES_EMAIL' => 'camille@example.com'];
        $this->secretSet = true;

        $this->actingAs($this->admin)->get(route('sales-account.edit'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('account', ['first_name' => 'Camille', 'last_name' => 'Martin', 'email' => 'camille@example.com', 'password_set' => true]));

        expect(collect(salesAccountRequests($this->mock, GetRepositoryVariable::class))->pluck('url')->all())->toBe([
            'https://api.github.com/repos/example/suitecrm-core/actions/variables/SALES_FIRST_NAME',
            'https://api.github.com/repos/example/suitecrm-core/actions/variables/SALES_LAST_NAME',
            'https://api.github.com/repos/example/suitecrm-core/actions/variables/SALES_EMAIL',
        ])->and(salesAccountRequests($this->mock, GetRepositorySecret::class)[0]['url'])
            ->toBe('https://api.github.com/repos/example/suitecrm-core/actions/secrets/SALES_PASSWORD_HASH');
    });

    it('reads the repository from the configuration', function (): void {
        config(['services.github.owner' => 'someone', 'demos.repository' => 'other-core']);

        $this->actingAs($this->admin)->get(route('sales-account.edit'))->assertOk();

        expect(salesAccountRequests($this->mock, GetRepositorySecret::class)[0]['url'])
            ->toStartWith('https://api.github.com/repos/someone/other-core/');
    });

    it('says when GitHub cannot be read', function (): void {
        MockClient::destroyGlobal();
        MockClient::global([GetRepositoryVariable::class => MockResponse::make(['message' => 'Bad credentials'], 401)]);

        $this->actingAs($this->admin)->get(route('sales-account.edit'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('account.password_set', false)
                ->where('loadError', __('sales_account.load_error', [
                    'reason' => __('repositories.errors.github', ['status' => 401, 'message' => 'Bad credentials']),
                ])));
    });
});

describe('saving', function (): void {
    it('creates the variables and the password hash the first time', function (): void {
        $password = typedPassword();

        $this->actingAs($this->admin)->put(route('sales-account.update'), [
            'first_name' => ' Camille ', 'last_name' => 'Martin', 'email' => 'Camille@Example.com',
            'password' => $password, 'password_confirmation' => $password,
        ])->assertRedirect(route('sales-account.edit'))
            ->assertSessionHasNoErrors()
            ->assertInertiaFlash('success', __('sales_account.flash.saved'));

        expect(collect(salesAccountRequests($this->mock, CreateRepositoryVariable::class))->pluck('body.value', 'body.name')->all())->toBe([
            'SALES_FIRST_NAME' => 'Camille', 'SALES_LAST_NAME' => 'Martin', 'SALES_EMAIL' => 'camille@example.com',
        ])->and(salesAccountRequests($this->mock, UpdateRepositoryVariable::class))->toBe([]);

        $secret = salesAccountRequests($this->mock, PutRepositorySecret::class);
        expect($secret)->toHaveCount(1)
            ->and($secret[0]['url'])->toBe('https://api.github.com/repos/example/suitecrm-core/actions/secrets/SALES_PASSWORD_HASH')
            ->and($secret[0]['body']['key_id'])->toBe('repo-key');

        // Only the hash went to GitHub, never the password.
        $hash = sodium_crypto_box_seal_open(base64_decode($secret[0]['body']['encrypted_value']), $this->box);
        expect($hash)->not->toBe($password)->not->toContain($password);
    });

    it('updates only the variables that changed', function (): void {
        $this->variables = ['SALES_FIRST_NAME' => 'Camille', 'SALES_LAST_NAME' => 'Martin', 'SALES_EMAIL' => 'camille@example.com'];
        $this->secretSet = true;

        $this->actingAs($this->admin)->put(route('sales-account.update'), [
            'first_name' => 'Camille', 'last_name' => 'Durand', 'email' => 'camille.durand@example.com',
        ])->assertSessionHasNoErrors();

        $updates = salesAccountRequests($this->mock, UpdateRepositoryVariable::class);
        expect(collect($updates)->pluck('body.value', 'body.name')->all())->toBe([
            'SALES_LAST_NAME' => 'Durand', 'SALES_EMAIL' => 'camille.durand@example.com',
        ])->and($updates[0]['url'])->toBe('https://api.github.com/repos/example/suitecrm-core/actions/variables/SALES_LAST_NAME')
            ->and(salesAccountRequests($this->mock, CreateRepositoryVariable::class))->toBe([]);
    });

    it('keeps the password set when the field is left empty', function (): void {
        $this->secretSet = true;

        $this->actingAs($this->admin)->put(route('sales-account.update'), [
            'first_name' => 'Camille', 'last_name' => 'Martin', 'email' => 'camille@example.com',
            'password' => '', 'password_confirmation' => '',
        ])->assertSessionHasNoErrors();

        expect(salesAccountRequests($this->mock, PutRepositorySecret::class))->toBe([])
            ->and(salesAccountRequests($this->mock, GetRepositoryPublicKey::class))->toBe([])
            ->and(salesAccountRequests($this->mock, CreateRepositoryVariable::class))->toHaveCount(3);
    });

    it('asks a password when none is set yet, and writes nothing', function (): void {
        $this->actingAs($this->admin)->put(route('sales-account.update'), [
            'first_name' => 'Camille', 'last_name' => 'Martin', 'email' => 'camille@example.com',
        ])->assertSessionHasErrors(['password' => __('sales_account.errors.password_required')]);

        expect(salesAccountRequests($this->mock, CreateRepositoryVariable::class))->toBe([])
            ->and(salesAccountRequests($this->mock, PutRepositorySecret::class))->toBe([]);
    });

    it('checks the values as the demo workflow does', function (): void {
        $password = typedPassword();

        $this->actingAs($this->admin)->put(route('sales-account.update'), [
            'first_name' => "Camille\nX", 'last_name' => str_repeat('a', 61), 'email' => 'camille@example',
            'password' => $password, 'password_confirmation' => $password.'x',
        ])->assertSessionHasErrors(['first_name', 'last_name', 'email', 'password']);

        $this->actingAs($this->admin)->put(route('sales-account.update'), [
            'first_name' => 'Camille', 'last_name' => 'Martin', 'email' => 'camille@example.com',
            'password' => 'short1', 'password_confirmation' => 'short1',
        ])->assertSessionHasErrors('password');

        expect(salesAccountRequests($this->mock, GetRepositoryVariable::class))->toBe([]);
    });
});

describe('the password', function (): void {
    it('reaches GitHub as the hash SuiteCRM checks', function (): void {
        $password = typedPassword();

        $this->actingAs($this->admin)->put(route('sales-account.update'), [
            'first_name' => 'Camille', 'last_name' => 'Martin', 'email' => 'camille@example.com',
            'password' => $password, 'password_confirmation' => $password,
        ])->assertSessionHasNoErrors();

        $secret = salesAccountRequests($this->mock, PutRepositorySecret::class)[0];
        $hash = sodium_crypto_box_seal_open(base64_decode($secret['body']['encrypted_value']), $this->box);

        // The format scripts/user.php of the core accepts (USER_PASSWORD_HASH)…
        expect($hash)->toMatch('/^\$2[aby]\$\d{2}\$[.\/A-Za-z0-9]{53}$/')
            // …and SuiteCRM's User::checkPasswordMD5(md5($password), $hash).
            ->and(password_verify(strtolower(md5($password)), $hash))->toBeTrue()
            ->and(password_verify(strtolower(md5($password.'x')), $hash))->toBeFalse()
            ->and(password_verify($password, $hash))->toBeFalse();
    });

    it('is kept nowhere: not in the database, the logs nor the page', function (): void {
        Log::spy();
        $password = typedPassword();

        $this->actingAs($this->admin)->followingRedirects()->put(route('sales-account.update'), [
            'first_name' => 'Camille', 'last_name' => 'Martin', 'email' => 'camille@example.com',
            'password' => $password, 'password_confirmation' => $password,
        ])->assertOk()
            ->assertDontSee($password, escape: false)
            ->assertInertia(fn (Assert $page) => $page->component('SalesAccount/Edit')->missing('account.password'));

        foreach (DB::connection()->getSchemaBuilder()->getTableListing() as $table) {
            expect(json_encode(DB::table($table)->get()))->not->toContain($password);
        }

        Log::shouldNotHaveReceived('error');
        Log::shouldNotHaveReceived('warning');
        Log::shouldNotHaveReceived('info');
    });
});

describe('a refusal of GitHub', function (): void {
    it('writes nothing more after the password is refused, and says so', function (): void {
        $this->refuse = [PutRepositorySecret::class, 'SALES_PASSWORD_HASH'];
        $password = typedPassword();

        $this->actingAs($this->admin)->put(route('sales-account.update'), [
            'first_name' => 'Camille', 'last_name' => 'Martin', 'email' => 'camille@example.com',
            'password' => $password, 'password_confirmation' => $password,
        ])->assertRedirect(route('sales-account.edit'))
            ->assertInertiaFlash('error', __('sales_account.flash.failed', [
                'reason' => __('repositories.errors.github', ['status' => 403, 'message' => 'Resource not accessible by integration']),
                'saved' => 'aucun',
                'not_saved' => 'mot de passe, prénom, nom, e-mail',
            ]));

        expect(salesAccountRequests($this->mock, CreateRepositoryVariable::class))->toBe([]);
    });

    it('says which settings were written before it', function (): void {
        $this->refuse = [CreateRepositoryVariable::class, 'SALES_EMAIL'];
        $password = typedPassword();

        $this->actingAs($this->admin)->put(route('sales-account.update'), [
            'first_name' => 'Camille', 'last_name' => 'Martin', 'email' => 'camille@example.com',
            'password' => $password, 'password_confirmation' => $password,
        ])->assertInertiaFlash('error', __('sales_account.flash.failed', [
            'reason' => __('repositories.errors.github', ['status' => 403, 'message' => 'Resource not accessible by integration']),
            'saved' => 'mot de passe, prénom, nom',
            'not_saved' => 'e-mail',
        ]));
    });
});

describe('access', function (): void {
    it('is kept to the administrators', function (): void {
        $this->actingAs(User::factory()->administrator()->create())->get(route('sales-account.edit'))->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('auth.can.manage_sales_account', true));

        foreach ([RoleName::Support, RoleName::Salesperson, RoleName::Consultant] as $role) {
            $this->actingAs(User::factory()->withRole($role)->create())->get(route('sales-account.edit'))->assertForbidden();
        }
    });

    it('is refused without the permission configuration.sales-account', function (): void {
        $user = User::factory()->withPermissions(PermissionName::ViewAllDemos)->create();
        $password = typedPassword();

        $this->actingAs($user)->get(route('sales-account.edit'))->assertForbidden();
        $this->actingAs($user)->put(route('sales-account.update'), [
            'first_name' => 'Camille', 'last_name' => 'Martin', 'email' => 'camille@example.com',
            'password' => $password, 'password_confirmation' => $password,
        ])->assertForbidden();
        $this->actingAs($user)->get(route('home'))
            ->assertInertia(fn (Assert $page) => $page->where('auth.can.manage_sales_account', false));

        expect($this->mock->getRecordedResponses())->toBe([]);
    });
});
