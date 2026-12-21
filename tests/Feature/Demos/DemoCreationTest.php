<?php

use App\Enums\DemoFailure;
use App\Enums\DemoStatus;
use App\Http\Integrations\GitHub\Auth\GitHubCredentials;
use App\Http\Integrations\GitHub\Requests\DispatchWorkflow;
use App\Http\Integrations\GitHub\Requests\GetWorkflowRun;
use App\Http\Integrations\GitHub\Requests\ListRunJobs;
use App\Jobs\FollowDemo;
use App\Models\Demo;
use App\Models\Extension;
use App\Models\Server;
use App\Models\User;
use Illuminate\Http\Testing\File;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Saloon\Http\Faking\MockClient;
use Saloon\Http\Faking\MockResponse;
use Tests\Fakes\FakeGitHubCredentials;

beforeEach(function (): void {
    Queue::fake();
    $this->app->instance(GitHubCredentials::class, new FakeGitHubCredentials);
    config([
        'services.github.owner' => 'example',
        'demos.domain' => 'example.com',
    ]);
    $this->creator = User::factory()->limitedToOwnDemos()->create();
    $this->server = Server::factory()->create(['name' => 'vps-one', 'host' => 'vps-one.example.com']);
});

afterEach(fn () => MockClient::destroyGlobal());

/**
 * GitHub, with the given answers on top of the usual ones.
 *
 * @param  array<class-string, MockResponse>  $responses
 */
function fakeGitHub(array $responses = []): MockClient
{
    return MockClient::global([
        DispatchWorkflow::class => MockResponse::make(['workflow_run_id' => 77, 'html_url' => 'https://github.com/example/suitecrm-core/actions/runs/77']),
        ...$responses,
    ]);
}

/**
 * A run of create-demo.yml as GitHub describes it.
 *
 * @param  list<array<string, mixed>>  $jobs
 * @return array<class-string, MockResponse>
 */
function gitHubRun(string $status, ?string $conclusion, array $jobs): array
{
    return [
        GetWorkflowRun::class => MockResponse::make([
            'id' => 4242, 'name' => 'Créer une démo', 'status' => $status, 'conclusion' => $conclusion,
            'html_url' => 'https://github.com/x', 'created_at' => '2026-12-12T09:30:00Z',
        ]),
        ListRunJobs::class => MockResponse::make(['total_count' => count($jobs), 'jobs' => $jobs]),
    ];
}

/**
 * A valid demo form, with the given fields changed.
 *
 * @param  array<string, mixed>  $fields
 * @return array<string, mixed>
 */
function demoForm(array $fields = []): array
{
    return [
        'client_name' => "L'Atelier Martin",
        'prospect_first_name' => 'Claire',
        'prospect_last_name' => 'Martin',
        'prospect_email' => 'Claire@Atelier-Martin.fr',
        'server_id' => Server::query()->value('id'),
        'extensions' => ['french-company-validation'],
        'demo_data' => true,
        ...$fields,
    ];
}

/**
 * A one-pixel PNG (the image has no GD extension to draw one).
 */
function pngFile(string $name): File
{
    return UploadedFile::fake()->createWithContent($name, (string) base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg=='));
}

describe('form', function (): void {
    it('offers the servers that host demos', function (): void {
        Server::factory()->create(['hosts_demos' => false]);

        $this->actingAs($this->creator)->get(route('demos.create'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Demos/Create')
                ->where('auth.can.create_demos', true)
                ->where('domain', 'example.com')
                ->has('servers', 1)
                ->where('servers.0.name', 'vps-one')
                ->has('extensions', 7));
    });

    it('lists a server that does not answer, but does not offer it', function (): void {
        $silent = Server::factory()->unreachable()->create(['name' => 'vps-two']);

        $this->actingAs($this->creator)->get(route('demos.create'))
            ->assertInertia(fn (Assert $page) => $page
                ->has('servers', 2)
                ->where('servers.0.name', 'vps-one')
                ->where('servers.0.unreachable', false)
                ->where('servers.0.unreachable_since', null)
                ->where('servers.1.name', 'vps-two')
                ->where('servers.1.unreachable', true)
                ->where('servers.1.unreachable_since', $silent->reachability_changed_at?->toIso8601String()));
    });

    it('is closed to guests and to people without a role', function (): void {
        $this->get(route('demos.create'))->assertRedirect(route('login'));

        $user = User::factory()->create();
        $this->actingAs($user)->get(route('demos.create'))->assertForbidden();
        $this->actingAs($user)->post(route('demos.store'), demoForm())->assertForbidden();
    });
});

describe('creation', function (): void {
    it('records the demo, launches the workflow and shows the password once', function (): void {
        $gitHub = fakeGitHub();

        $response = $this->actingAs($this->creator)->post(route('demos.store'), demoForm());

        $demo = Demo::query()->sole();
        $response->assertRedirect(route('demos.show', $demo));

        expect($demo->slug)->toBe('l-atelier-martin')
            ->and($demo->status)->toBe(DemoStatus::Creating)
            ->and($demo->run_id)->toBe(77)
            ->and($demo->user_id)->toBe($this->creator->id)
            ->and($demo->logo_url)->toBeNull()
            ->and($demo->extensions->pluck('slug')->all())->toBe(['french-company-fields', 'french-company-validation']);

        $password = null;
        $this->get(route('demos.show', $demo))->assertInertia(function (Assert $page) use (&$password): void {
            $password = $page->toArray()['flash']['prospect_password'] ?? null;
            $page->component('Demos/Show')
                ->where('demo.host', 'demo-l-atelier-martin.example.com')
                ->where('demo.prospect.login', 'claire.martin')
                ->where('demo.run_url', null)
                ->has('demo.stages', 3);
        });
        expect($password)->toBeString()->toHaveLength(16);

        $this->get(route('demos.show', $demo))->assertInertia(fn (Assert $page) => $page->missingFlash('prospect_password'));

        $gitHub->assertSent(function (DispatchWorkflow $request) use ($password): bool {
            $inputs = $request->body()->all()['inputs'];

            expect($inputs)->toMatchArray([
                'client' => 'l-atelier-martin',
                'extensions' => 'french-company-fields french-company-validation',
                'prospect_email' => 'claire@atelier-martin.fr',
                'logo_url' => '',
                'demo_data' => 'true',
                'server_host' => 'vps-one.example.com',
                'server_host_key' => $this->server->ssh_host_key,
            ])
                ->and(json_encode($inputs))->not->toContain($password)
                ->and(password_verify(md5($password), $inputs['prospect_password_hash']))->toBeTrue();

            return true;
        });

        Queue::assertPushed(FollowDemo::class, fn (FollowDemo $job): bool => $job->runId === 77);
    });

    it('serves the logo to the workflow, without naming the client', function (): void {
        Storage::fake('public');
        $gitHub = fakeGitHub();

        $this->actingAs($this->creator)
            ->post(route('demos.store'), demoForm(['logo' => pngFile('atelier-martin.png')]))
            ->assertSessionHasNoErrors();

        $url = (string) Demo::query()->sole()->logo_url;
        expect($url)->toMatch('#/storage/logos/[0-9a-f-]{36}\.png$#');
        Storage::disk('public')->assertExists('logos/'.basename($url));
        $gitHub->assertSent(fn (DispatchWorkflow $request): bool => $request->body()->all()['inputs']['logo_url'] === $url);
    });

    it('refuses a logo where GitHub cannot download it', function (): void {
        config(['demos.logos' => false]);
        $gitHub = fakeGitHub();

        $this->actingAs($this->creator)->get(route('demos.create'))
            ->assertInertia(fn (Assert $page) => $page->where('acceptsLogo', false));
        $this->post(route('demos.store'), demoForm(['logo' => pngFile('logo.png')]))->assertSessionHasErrors('logo');

        expect(Demo::query()->count())->toBe(0);
        $gitHub->assertNothingSent();
    });

    it('records nothing when the logo cannot be published', function (): void {
        $gitHub = fakeGitHub();
        Storage::shouldReceive('disk->putFileAs')->andReturnFalse();

        $this->actingAs($this->creator)
            ->post(route('demos.store'), demoForm(['logo' => pngFile('logo.png')]))
            ->assertSessionHasErrors(['logo' => __('demos.errors.logo_not_published')]);

        expect(Demo::query()->count())->toBe(0);
        $gitHub->assertNotSent(DispatchWorkflow::class);
    });

    it('keeps the demo as failed when GitHub refuses the request', function (): void {
        fakeGitHub([DispatchWorkflow::class => MockResponse::make(['message' => 'Forbidden'], 403)]);

        $this->actingAs($this->creator)->post(route('demos.store'), demoForm());

        $demo = Demo::query()->sole();
        expect($demo->status)->toBe(DemoStatus::Failed)->and($demo->failure)->toBe(DemoFailure::Launch);
        Queue::assertNothingPushed();

        $this->get(route('demos.show', $demo))
            ->assertInertia(fn (Assert $page) => $page->where('demo.can.retry', true)->missingFlash('prospect_password'));
    });

    it('refuses a form the workflows would refuse', function (string $field, mixed $value): void {
        $gitHub = fakeGitHub();
        Demo::factory()->create(['slug' => 'taken']);

        $this->actingAs($this->creator)
            ->post(route('demos.store'), demoForm([$field => value($value)]))
            ->assertSessionHasErrors($field);

        expect(Demo::query()->count())->toBe(1);
        $gitHub->assertNothingSent();
    })->with([
        'no client' => ['client_name', ''],
        'no letter in the client' => ['client_name', '!!!'],
        'address too long' => ['client_name', str_repeat('a', 36)],
        'permanent demo' => ['client_name', 'Core'],
        'demo that exists' => ['client_name', 'Täken'],
        'no first name' => ['prospect_first_name', ''],
        'no last name' => ['prospect_last_name', ''],
        'line break in a name' => ['prospect_first_name', "Claire\nUSER_NAME=admin"],
        'invalid e-mail' => ['prospect_email', 'claire'],
        'unknown server' => ['server_id', 999],
        'logo that is not an image' => ['logo', fn () => UploadedFile::fake()->create('logo.svg', 10, 'image/svg+xml')],
        'logo too heavy' => ['logo', fn () => pngFile('logo.png')->size(2049)],
    ]);

    it('refuses an extension unknown, deactivated or of the core', function (string $slug, string $reason, string $name): void {
        $gitHub = fakeGitHub();
        Extension::factory()->inactive()->create(['slug' => 'old-thing', 'name' => 'Old thing']);

        $this->actingAs($this->creator)
            ->post(route('demos.store'), demoForm(['extensions' => ['pwa', $slug]]))
            ->assertSessionHasErrors(['extensions.1' => __("extensions.validation.{$reason}", ['name' => $name])]);

        expect(Demo::query()->count())->toBe(0);
        $gitHub->assertNothingSent();
    })->with([
        'unknown' => ['nope', 'unknown', 'nope'],
        'deactivated' => ['old-thing', 'inactive', 'Old thing'],
        'of the core' => ['upstream-fixes', 'core', 'Correctifs de SuiteCRM'],
    ]);

    it('refuses a server that does not host demos', function (): void {
        $server = Server::factory()->create(['hosts_demos' => false]);

        $this->actingAs($this->creator)
            ->post(route('demos.store'), demoForm(['server_id' => $server->id]))
            ->assertSessionHasErrors('server_id');
    });
});

describe('follow-up', function (): void {
    it('says on its page whether the demo was created with the demonstration data', function (bool $demoData): void {
        $demo = Demo::factory()->create(['demo_data' => $demoData]);

        $this->actingAs($demo->creator->addRole('salesperson'))->get(route('demos.show', $demo))
            ->assertInertia(fn (Assert $page) => $page->component('Demos/Show')->where('demo.demo_data', $demoData));
    })->with([true, false]);

    it('records the stages and comes back while the run goes on', function (): void {
        fakeGitHub(gitHubRun('in_progress', null, [
            ['id' => 1, 'name' => 'deploy / deploy', 'status' => 'completed', 'conclusion' => 'success', 'steps' => [], 'started_at' => '2026-12-12T09:30:00Z', 'completed_at' => '2026-12-12T09:30:52Z'],
            ['id' => 2, 'name' => 'configure / configure', 'status' => 'in_progress', 'conclusion' => null, 'steps' => [], 'started_at' => '2026-12-12T09:30:55Z', 'completed_at' => null],
        ]));
        $demo = Demo::factory()->create(['demo_data' => true]);

        $job = (new FollowDemo($demo, 4242))->withFakeQueueInteractions();
        app()->call([$job, 'handle']);

        $job->assertReleased(FollowDemo::INTERVAL);
        expect($demo->refresh()->status)->toBe(DemoStatus::Creating);

        $this->actingAs($demo->creator->addRole('salesperson'))->get(route('demos.show', $demo))
            ->assertInertia(fn (Assert $page) => $page
                ->where('demo.stages.0.status', 'done')
                ->where('demo.stages.1.status', 'running')
                ->where('demo.stages.2.status', 'pending'));
    });

    it('ends with the run', function (string $conclusion, DemoStatus $status, ?DemoFailure $failure): void {
        fakeGitHub(gitHubRun('completed', $conclusion, []));
        $demo = Demo::factory()->create();

        $job = (new FollowDemo($demo, 4242))->withFakeQueueInteractions();
        app()->call([$job, 'handle']);

        $job->assertNotReleased();
        expect($demo->refresh()->status)->toBe($status)->and($demo->failure)->toBe($failure);
    })->with([
        ['success', DemoStatus::Ready, null],
        ['failure', DemoStatus::Failed, DemoFailure::Workflow],
        ['cancelled', DemoStatus::Failed, DemoFailure::Workflow],
    ]);

    it('leaves alone a demo launched again since', function (): void {
        $gitHub = fakeGitHub();
        $demo = Demo::factory()->create(['run_id' => 5000]);

        $job = (new FollowDemo($demo, 4242))->withFakeQueueInteractions();
        app()->call([$job, 'handle']);
        $job->failed(null);

        $gitHub->assertNothingSent();
        expect($demo->refresh()->status)->toBe(DemoStatus::Creating);
    });

    it('marks as lost a demo that cannot be followed', function (): void {
        $demo = Demo::factory()->create();

        (new FollowDemo($demo, 4242))->failed(new RuntimeException('GitHub is down'));

        expect($demo->refresh()->failure)->toBe(DemoFailure::Lost);
    });
});

describe('access to a demo', function (): void {
    it('is for its creator and the people who see every demo', function (): void {
        $demo = Demo::factory()->for($this->creator, 'creator')->create();

        $this->actingAs($this->creator)->get(route('demos.show', $demo))->assertOk();
        $this->actingAs(User::factory()->limitedToOwnDemos()->create())->get(route('demos.show', $demo))->assertForbidden();
        $this->actingAs(User::factory()->administrator()->create())->get(route('demos.show', $demo))
            ->assertInertia(fn (Assert $page) => $page->where('demo.run_url', $demo->run_url));
    });

    it('lets a failed creation, and only that, be launched again', function (): void {
        $gitHub = fakeGitHub();
        $failed = Demo::factory()->failed()->for($this->creator, 'creator')->create();
        $creating = Demo::factory()->for($this->creator, 'creator')->create();

        $this->actingAs(User::factory()->limitedToOwnDemos()->create())->post(route('demos.retry', $failed))->assertForbidden();
        $this->actingAs($this->creator)->post(route('demos.retry', $creating))->assertForbidden();
        $gitHub->assertNothingSent();

        $this->actingAs($this->creator)->post(route('demos.retry', $failed))->assertRedirect(route('demos.show', $failed));

        expect($failed->refresh()->status)->toBe(DemoStatus::Creating)
            ->and($failed->failure)->toBeNull()
            ->and($failed->run_id)->toBe(77);
        Queue::assertPushed(FollowDemo::class, 1);
    });
});

describe('server reachability', function (): void {
    it('refuses a server that does not answer, and launches nothing', function (): void {
        $gitHub = fakeGitHub();
        $silent = Server::factory()->unreachable()->create();

        $this->actingAs($this->creator)->post(route('demos.store'), demoForm(['server_id' => $silent->id]))
            ->assertSessionHasErrors(['server_id' => __('demos.errors.server_unreachable')]);

        expect(Demo::query()->count())->toBe(0);
        $gitHub->assertNothingSent();
    });

    it('accepts a server that answers, or that was never checked', function (): void {
        fakeGitHub();

        $this->actingAs($this->creator)->post(route('demos.store'), demoForm())->assertSessionHasNoErrors();

        $this->server->forceFill(['reachable' => true, 'reachability_checked_at' => now()])->save();
        $this->actingAs($this->creator)->post(route('demos.store'), demoForm(['client_name' => 'Ferme Durand']))
            ->assertSessionHasNoErrors();

        expect(Demo::query()->count())->toBe(2);
    });

    it('does not launch a failed creation again while its server does not answer', function (): void {
        $gitHub = fakeGitHub();
        $failed = Demo::factory()->failed()->for($this->creator, 'creator')->for($this->server)->create();
        $this->server->forceFill(['reachable' => false, 'reachability_checked_at' => now(), 'reachability_changed_at' => now()])->save();

        $this->actingAs($this->creator)->post(route('demos.retry', $failed))->assertRedirect(route('demos.show', $failed));

        expect($failed->refresh()->status)->toBe(DemoStatus::Failed);
        $gitHub->assertNothingSent();
        Queue::assertNothingPushed();
        $this->get(route('demos.show', $failed))->assertInertia(fn (Assert $page) => $page
            ->hasFlash('error', __('demos.flash.server_unreachable', ['server' => 'vps-one'])));
    });
});
