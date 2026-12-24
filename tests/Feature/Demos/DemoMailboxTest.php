<?php

use App\Actions\Demos\LaunchDemo;
use App\Enums\RoleName;
use App\Http\Integrations\GitHub\Auth\GitHubCredentials;
use App\Http\Integrations\GitHub\Requests\DispatchWorkflow;
use App\Models\Demo;
use App\Models\User;
use App\Support\MailpitPassword;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;
use Inertia\Testing\AssertableInertia as Assert;
use Saloon\Http\Faking\MockClient;
use Saloon\Http\Faking\MockResponse;
use Tests\Fakes\FakeGitHubCredentials;

/*
 * The demo's mailbox (Mailpit): the suite-manager chooses its password, keeps
 * it encrypted, sends only its bcrypt hash to create-demo.yml, and gives it
 * back on the demo's page.
 */

/**
 * What deploy.yml of the devkit accepts as mailpit_password_hash.
 */
const MAILPIT_HASH_FORMAT = '/^\$2[aby]\$[0-9]{2}\$[.\/A-Za-z0-9]{53}$/';

beforeEach(function (): void {
    Queue::fake();
    $this->app->instance(GitHubCredentials::class, new FakeGitHubCredentials);
    config(['services.github.owner' => 'example', 'demos.domain' => 'example.com']);
    $this->creator = User::factory()->limitedToOwnDemos()->create(['email' => 'sales@example.test']);
    $this->mailboxPassword = MailpitPassword::generate();
});

afterEach(fn () => MockClient::destroyGlobal());

/**
 * GitHub accepting create-demo.yml; keeps the inputs of each launch.
 *
 * @param  list<array<string, string>>  $inputs
 */
function gitHubKeepingInputs(array &$inputs): MockClient
{
    return MockClient::global([
        DispatchWorkflow::class => function ($pendingRequest) use (&$inputs): MockResponse {
            $inputs[] = $pendingRequest->body()->all()['inputs'];

            return MockResponse::make(['workflow_run_id' => 77, 'html_url' => 'https://github.com/example/suitecrm-core/actions/runs/77']);
        },
    ]);
}

/**
 * @param  array<string, mixed>  $attributes
 */
function readyDemoOf(User $creator, array $attributes = []): Demo
{
    return Demo::factory()->ready()->for($creator, 'creator')->create([
        'slug' => 'atelier-martin',
        'mailpit_password' => test()->mailboxPassword,
        ...$attributes,
    ]);
}

describe('creation', function (): void {
    it('chooses the password and sends only its bcrypt hash', function (): void {
        $inputs = [];
        gitHubKeepingInputs($inputs);
        $demo = Demo::factory()->for($this->creator, 'creator')->create(['mailpit_password' => null]);

        app(LaunchDemo::class)->handle($demo);

        $password = $demo->fresh()?->mailpit_password;
        expect($password)->toMatch('/^[a-hjkmnp-z2-9]{4}(-[a-hjkmnp-z2-9]{4}){3}$/');

        [$sent] = $inputs;
        expect($sent['mailpit_password_hash'])->toMatch(MAILPIT_HASH_FORMAT)
            ->and(password_verify((string) $password, $sent['mailpit_password_hash']))->toBeTrue()
            ->and(json_encode($sent))->not->toContain((string) $password);
    });

    it('keeps the password encrypted', function (): void {
        $demo = readyDemoOf($this->creator);

        $stored = DB::table('demos')->where('id', $demo->id)->value('mailpit_password');

        expect($stored)->toBeString()->not->toContain($this->mailboxPassword)
            ->and(decrypt($stored, false))->toBe($this->mailboxPassword)
            ->and($demo->toArray())->not->toHaveKey('mailpit_password');
    });

    it('sends the same password again on a retry', function (): void {
        $inputs = [];
        gitHubKeepingInputs($inputs);
        $demo = Demo::factory()->for($this->creator, 'creator')->create(['mailpit_password' => null]);

        app(LaunchDemo::class)->handle($demo);
        $password = (string) $demo->fresh()?->mailpit_password;
        app(LaunchDemo::class)->handle($demo->fresh() ?? $demo);

        expect($demo->fresh()?->mailpit_password)->toBe($password)
            ->and($inputs)->toHaveCount(2)
            ->and(password_verify($password, $inputs[1]['mailpit_password_hash']))->toBeTrue();
    });

    it('gives a different password to each demo', function (): void {
        expect(MailpitPassword::generate())->not->toBe(MailpitPassword::generate());
    });
});

describe('page', function (): void {
    it('shows the mailbox of a ready demo, without its password', function (): void {
        $demo = readyDemoOf($this->creator);

        $this->actingAs($this->creator)->get(route('demos.show', $demo))
            ->assertInertia(fn (Assert $page) => $page
                ->where('demo.mailbox', [
                    'url' => 'https://mail-demo-atelier-martin.example.com',
                    'login' => 'demo',
                    'password_known' => true,
                ]))
            ->assertDontSee($this->mailboxPassword);
    });

    it('says when the password was chosen on the server', function (): void {
        $demo = readyDemoOf($this->creator, ['mailpit_password' => null]);

        $this->actingAs($this->creator)->get(route('demos.show', $demo))
            ->assertInertia(fn (Assert $page) => $page->where('demo.mailbox.password_known', false));
        $this->getJson(route('demos.mailbox-password', $demo))->assertNotFound();
    });

    it('never puts the password in the list', function (): void {
        readyDemoOf($this->creator);

        $response = $this->actingAs($this->creator)->getJson(route('demos.data', ['draw' => 1, 'start' => 0, 'length' => 25]));

        $response->assertOk()->assertJsonPath('data.0.mailbox.password_known', true);
        expect($response->getContent())->not->toContain($this->mailboxPassword)
            ->not->toContain('mailpit_password');
    });
});

describe('password', function (): void {
    it('gives the password to who sees the demo, and writes it in the log without the password', function (): void {
        Log::spy();
        $demo = readyDemoOf($this->creator);

        $this->actingAs($this->creator)->getJson(route('demos.mailbox-password', $demo))
            ->assertOk()
            ->assertExactJson(['password' => $this->mailboxPassword])
            ->assertHeader('Cache-Control', 'no-store, private');

        Log::shouldHaveReceived('info')->once()->with('Demo mailbox password shown', [
            'user' => 'sales@example.test',
            'demo' => 'demo-atelier-martin',
        ]);
    });

    it('never writes the password in the log, from creation to showing', function (): void {
        $logFile = sys_get_temp_dir().'/mailbox-test-'.bin2hex(random_bytes(6)).'.log';
        config(['logging.default' => 'single', 'logging.channels.single.path' => $logFile, 'logging.channels.single.level' => 'debug']);
        Log::forgetChannel('single');
        $inputs = [];
        gitHubKeepingInputs($inputs);
        $demo = Demo::factory()->for($this->creator, 'creator')->create(['mailpit_password' => null]);

        app(LaunchDemo::class)->handle($demo);
        $demo->refresh()->update(['status' => 'ready']);
        $this->actingAs($this->creator)->getJson(route('demos.mailbox-password', $demo))->assertOk();

        $log = (string) file_get_contents($logFile);
        @unlink($logFile);
        expect($log)->toContain('Demo mailbox password shown')
            ->not->toContain((string) $demo->mailpit_password)
            ->not->toContain($inputs[0]['mailpit_password_hash']);
    });

    it('writes each showing in the log', function (): void {
        Log::spy();
        $demo = readyDemoOf($this->creator);

        $this->actingAs($this->creator)->getJson(route('demos.mailbox-password', $demo))->assertOk();
        $this->getJson(route('demos.mailbox-password', $demo))->assertOk();

        Log::shouldHaveReceived('info')->twice();
    });

    it('is kept to the people who see the demo', function (): void {
        $demo = readyDemoOf($this->creator);

        $this->getJson(route('demos.mailbox-password', $demo))->assertUnauthorized();

        $otherSalesperson = User::factory()->limitedToOwnDemos()->create();
        $this->actingAs($otherSalesperson)->getJson(route('demos.mailbox-password', $demo))->assertForbidden();

        foreach (RoleName::cases() as $role) {
            $this->actingAs(User::factory()->withRole($role)->create())
                ->getJson(route('demos.mailbox-password', $demo))
                ->assertStatus($role === RoleName::Consultant ? 403 : 200);
        }
    });

    it('waits for the demo to be ready', function (): void {
        $demo = readyDemoOf($this->creator, ['status' => 'creating']);

        $this->actingAs($this->creator)->getJson(route('demos.mailbox-password', $demo))->assertForbidden();
        $this->get(route('demos.show', $demo))
            ->assertInertia(fn (Assert $page) => $page->where('demo.status', 'creating'));
    });
});
