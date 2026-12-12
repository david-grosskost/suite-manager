<?php

use App\Enums\DemoExtension;
use App\Enums\DemoFailure;
use App\Enums\DemoStatus;
use App\Http\Integrations\GitHub\Requests\CreateFile;
use App\Http\Integrations\GitHub\Requests\DispatchWorkflow;
use App\Http\Integrations\GitHub\Requests\GetWorkflowRun;
use App\Http\Integrations\GitHub\Requests\ListRunJobs;
use App\Jobs\FollowDemoCreation;
use App\Models\Demo;
use App\Models\Server;
use App\Models\User;
use Illuminate\Http\Testing\File;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Queue;
use Inertia\Testing\AssertableInertia as Assert;
use Saloon\Http\Faking\MockClient;
use Saloon\Http\Faking\MockResponse;

beforeEach(function (): void {
    Queue::fake();
    config([
        'services.github.token' => 'main-token',
        'services.github.assets_token' => 'assets-token',
        'services.github.owner' => 'example',
        'demos.domain' => 'example.com',
    ]);
    $this->salesperson = User::factory()->salesperson()->create();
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
        CreateFile::class => MockResponse::make(['content' => ['download_url' => 'https://raw.githubusercontent.com/example/suite-manager-assets/main/logos/a.png?token=temporary']], 201),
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
    it('offers the servers in service that host demos', function (): void {
        Server::factory()->create(['hosts_demos' => false]);
        Server::factory()->retired()->create();

        $this->actingAs($this->salesperson)->get(route('demos.create'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Demos/Create')
                ->where('auth.can.create_demos', true)
                ->where('domain', 'example.com')
                ->has('servers', 1)
                ->where('servers.0.name', 'vps-one')
                ->has('extensions', 7));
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

        $response = $this->actingAs($this->salesperson)->post(route('demos.store'), demoForm());

        $demo = Demo::query()->sole();
        $response->assertRedirect(route('demos.show', $demo));

        expect($demo->slug)->toBe('l-atelier-martin')
            ->and($demo->status)->toBe(DemoStatus::Creating)
            ->and($demo->run_id)->toBe(77)
            ->and($demo->user_id)->toBe($this->salesperson->id)
            ->and($demo->logo_url)->toBeNull()
            ->and($demo->extensions->all())->toBe([DemoExtension::FrenchCompanyFields, DemoExtension::FrenchCompanyValidation]);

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

        $gitHub->assertNotSent(CreateFile::class);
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

        Queue::assertPushed(FollowDemoCreation::class, fn (FollowDemoCreation $job): bool => $job->runId === 77);
    });

    it('publishes the logo with its own token, without naming the client', function (): void {
        $gitHub = fakeGitHub();

        $this->actingAs($this->salesperson)
            ->post(route('demos.store'), demoForm(['logo' => pngFile('atelier-martin.png')]))
            ->assertSessionHasNoErrors();

        // The temporary token of the address is dropped.
        expect(Demo::query()->sole()->logo_url)->toBe('https://raw.githubusercontent.com/example/suite-manager-assets/main/logos/a.png');

        $gitHub->assertSent(function ($request, $response): bool {
            if (! $request instanceof CreateFile) {
                return false;
            }

            $pending = $response->getPendingRequest();

            return $pending->headers()->get('Authorization') === 'Bearer assets-token'
                && preg_match('#/repos/example/suite-manager-assets/contents/logos/[0-9a-f-]{36}\.png$#', $pending->getUrl()) === 1
                && $request->body()->get('message') === 'Add a logo';
        });
    });

    it('records nothing when the logo cannot be published', function (): void {
        $gitHub = fakeGitHub([CreateFile::class => MockResponse::make(['message' => 'Not Found'], 404)]);

        $this->actingAs($this->salesperson)
            ->post(route('demos.store'), demoForm(['logo' => pngFile('logo.png')]))
            ->assertSessionHasErrors(['logo' => __('demos.errors.logo_not_published')]);

        expect(Demo::query()->count())->toBe(0);
        $gitHub->assertNotSent(DispatchWorkflow::class);
    });

    it('keeps the demo as failed when GitHub refuses the request', function (): void {
        fakeGitHub([DispatchWorkflow::class => MockResponse::make(['message' => 'Forbidden'], 403)]);

        $this->actingAs($this->salesperson)->post(route('demos.store'), demoForm());

        $demo = Demo::query()->sole();
        expect($demo->status)->toBe(DemoStatus::Failed)->and($demo->failure)->toBe(DemoFailure::Launch);
        Queue::assertNothingPushed();

        $this->get(route('demos.show', $demo))
            ->assertInertia(fn (Assert $page) => $page->where('demo.can.retry', true)->missingFlash('prospect_password'));
    });

    it('refuses a form the workflows would refuse', function (string $field, mixed $value): void {
        $gitHub = fakeGitHub();
        Demo::factory()->create(['slug' => 'taken']);

        $this->actingAs($this->salesperson)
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
        'no last name' => ['prospect_last_name', ''],
        'line break in a name' => ['prospect_first_name', "Claire\nUSER_NAME=admin"],
        'invalid e-mail' => ['prospect_email', 'claire'],
        'unknown server' => ['server_id', 999],
        'logo that is not an image' => ['logo', fn () => UploadedFile::fake()->create('logo.svg', 10, 'image/svg+xml')],
        'logo too heavy' => ['logo', fn () => pngFile('logo.png')->size(2049)],
    ]);

    it('refuses a server that does not host demos', function (): void {
        $server = Server::factory()->create(['hosts_demos' => false]);

        $this->actingAs($this->salesperson)
            ->post(route('demos.store'), demoForm(['server_id' => $server->id]))
            ->assertSessionHasErrors('server_id');
    });
});

describe('follow-up', function (): void {
    it('records the stages and comes back while the run goes on', function (): void {
        fakeGitHub(gitHubRun('in_progress', null, [
            ['id' => 1, 'name' => 'deploy / deploy', 'status' => 'completed', 'conclusion' => 'success', 'steps' => [], 'started_at' => '2026-12-12T09:30:00Z', 'completed_at' => '2026-12-12T09:30:52Z'],
            ['id' => 2, 'name' => 'configure / configure', 'status' => 'in_progress', 'conclusion' => null, 'steps' => [], 'started_at' => '2026-12-12T09:30:55Z', 'completed_at' => null],
        ]));
        $demo = Demo::factory()->create(['demo_data' => true]);

        $job = (new FollowDemoCreation($demo, 4242))->withFakeQueueInteractions();
        app()->call([$job, 'handle']);

        $job->assertReleased(FollowDemoCreation::INTERVAL);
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

        $job = (new FollowDemoCreation($demo, 4242))->withFakeQueueInteractions();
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

        $job = (new FollowDemoCreation($demo, 4242))->withFakeQueueInteractions();
        app()->call([$job, 'handle']);
        $job->failed(null);

        $gitHub->assertNothingSent();
        expect($demo->refresh()->status)->toBe(DemoStatus::Creating);
    });

    it('marks as lost a demo that cannot be followed', function (): void {
        $demo = Demo::factory()->create();

        (new FollowDemoCreation($demo, 4242))->failed(new RuntimeException('GitHub is down'));

        expect($demo->refresh()->failure)->toBe(DemoFailure::Lost);
    });
});

describe('access to a demo', function (): void {
    it('is for its salesperson and the roles that see every demo', function (): void {
        $demo = Demo::factory()->for($this->salesperson, 'creator')->create();

        $this->actingAs($this->salesperson)->get(route('demos.show', $demo))->assertOk();
        $this->actingAs(User::factory()->salesperson()->create())->get(route('demos.show', $demo))->assertForbidden();
        $this->actingAs(User::factory()->administrator()->create())->get(route('demos.show', $demo))
            ->assertInertia(fn (Assert $page) => $page->where('demo.run_url', $demo->run_url));
    });

    it('lets a failed creation, and only that, be launched again', function (): void {
        $gitHub = fakeGitHub();
        $failed = Demo::factory()->failed()->for($this->salesperson, 'creator')->create();
        $creating = Demo::factory()->for($this->salesperson, 'creator')->create();

        $this->actingAs(User::factory()->salesperson()->create())->post(route('demos.retry', $failed))->assertForbidden();
        $this->actingAs($this->salesperson)->post(route('demos.retry', $creating))->assertForbidden();
        $gitHub->assertNothingSent();

        $this->actingAs($this->salesperson)->post(route('demos.retry', $failed))->assertRedirect(route('demos.show', $failed));

        expect($failed->refresh()->status)->toBe(DemoStatus::Creating)
            ->and($failed->failure)->toBeNull()
            ->and($failed->run_id)->toBe(77);
        Queue::assertPushed(FollowDemoCreation::class, 1);
    });
});
