<?php

use App\Enums\ClientStep;
use App\Enums\DemoFailure;
use App\Enums\RoleName;
use App\Http\Integrations\GitHub\Auth\GitHubCredentials;
use App\Models\Client;
use App\Models\ClientMove;
use App\Models\ClientRetirement;
use App\Models\ClientSnapshot;
use App\Models\Demo;
use App\Models\Extension;
use App\Models\HostingProvider;
use App\Models\Server;
use App\Models\User;
use App\Support\Clients\HostResolver;
use App\Support\Network\PortProbe;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Route as Router;
use Illuminate\Support\Str;
use Saloon\Http\Faking\MockClient;
use Saloon\Http\Faking\MockResponse;
use Tests\Fakes\FakeGitHubCredentials;
use Tests\Fakes\FakeHostResolver;
use Tests\Fakes\FakePortProbe;

/*
 * Every address of the application against every role. A new route fails the
 * first test until it has its line here. GitHub is a MockClient that is down:
 * what matters is who gets past the door.
 */

const EVERYONE = [RoleName::Administrator, RoleName::Support, RoleName::Salesperson, RoleName::Consultant];
const DEMO_MAKERS = [RoleName::Administrator, RoleName::Support, RoleName::Salesperson];
const WATCHERS = [RoleName::Administrator, RoleName::Support, RoleName::Consultant];
const DEVELOPERS = [RoleName::Administrator, RoleName::Support];
const ADMINISTRATORS = [RoleName::Administrator];

const ROUTE_ACCESS = [
    'GET /' => EVERYONE,
    'POST logout' => EVERYONE,
    'GET user/confirm-password' => EVERYONE,
    'POST user/confirm-password' => EVERYONE,
    'GET user/confirmed-password-status' => EVERYONE,
    'GET profile' => EVERYONE,
    'PUT profile' => EVERYONE,
    'PUT profile/password' => EVERYONE,
    'POST profile/push-subscriptions' => EVERYONE,
    'DELETE profile/push-subscriptions' => EVERYONE,

    'GET demos' => EVERYONE,
    'GET demos/data' => EVERYONE,
    'GET demos/{demo}' => EVERYONE,
    'GET demos/create' => DEMO_MAKERS,
    'POST demos' => DEMO_MAKERS,
    'POST demos/{demo}/retry' => DEMO_MAKERS,
    'POST demos/{demo}/prospect-password' => DEMO_MAKERS,
    'POST demos/{demo}/extensions' => DEMO_MAKERS,
    'POST demos/{demo}/extensions/retry' => DEMO_MAKERS,
    'POST demos/{demo}/update' => DEMO_MAKERS,
    'DELETE demos/{demo}' => DEMO_MAKERS,
    'DELETE demos/{demo}/listing' => DEMO_MAKERS,
    'GET demos/{demo}/mailbox-password' => DEMO_MAKERS,
    'GET demos/{demo}/database' => DEVELOPERS,

    'GET clients' => EVERYONE,
    'GET clients/data' => EVERYONE,
    'POST clients/refresh' => EVERYONE,
    'GET clients/{slug}' => EVERYONE,
    'GET clients/new/{demo}' => DEMO_MAKERS,
    'POST clients/new/{demo}' => DEMO_MAKERS,
    'POST clients/creation/{client}/retry' => DEMO_MAKERS,
    'GET clients/{slug}/deploy' => DEVELOPERS,
    'POST clients/{slug}/deploy' => DEVELOPERS,
    'GET clients/{slug}/staging' => DEVELOPERS,
    'POST clients/{slug}/staging' => DEVELOPERS,
    'GET clients/{slug}/extensions' => DEVELOPERS,
    'POST clients/{slug}/extensions' => DEVELOPERS,
    'GET clients/{slug}/mail' => DEVELOPERS,
    'PUT clients/{slug}/mail' => DEVELOPERS,
    'GET clients/{slug}/standby' => DEVELOPERS,
    'PUT clients/{slug}/standby' => DEVELOPERS,
    'POST clients/{slug}/scan' => DEVELOPERS,
    'POST clients/{slug}/move' => DEVELOPERS,
    'POST clients/moves/{move}/retry' => DEVELOPERS,
    'POST clients/moves/{move}/cleaned' => DEVELOPERS,
    'POST clients/moves/{move}/abandon' => ADMINISTRATORS,
    'POST clients/{slug}/retire' => ADMINISTRATORS,
    'GET clients/retirements/{retirement}' => ADMINISTRATORS,
    'POST clients/retirements/{retirement}/retry' => ADMINISTRATORS,
    'POST clients/retirements/{retirement}/abandon' => ADMINISTRATORS,

    'GET monitoring' => WATCHERS,
    'POST monitoring/refresh' => WATCHERS,

    'GET extensions' => ADMINISTRATORS,
    'GET extensions/data' => ADMINISTRATORS,
    'POST extensions/sync' => ADMINISTRATORS,
    'PATCH extensions/{extension}' => ADMINISTRATORS,
    'GET configuration' => ADMINISTRATORS,
    'GET configuration/repositories' => ADMINISTRATORS,
    'POST configuration/repositories/sync' => ADMINISTRATORS,
    'GET configuration/auto-merge' => ADMINISTRATORS,
    'POST configuration/auto-merge/check' => ADMINISTRATORS,
    'GET configuration/sales-account' => ADMINISTRATORS,
    'PUT configuration/sales-account' => ADMINISTRATORS,
    // Former addresses: a redirect to the ones above, which refuse.
    'ANY repositories' => EVERYONE,
    'ANY auto-merge' => EVERYONE,

    'GET servers' => ADMINISTRATORS,
    'GET servers/data' => ADMINISTRATORS,
    'GET servers/create' => ADMINISTRATORS,
    'POST servers' => ADMINISTRATORS,
    'GET servers/{server}/edit' => ADMINISTRATORS,
    'PUT servers/{server}' => ADMINISTRATORS,
    'DELETE servers/{server}' => ADMINISTRATORS,
    'POST servers/{server}/reachability' => ADMINISTRATORS,
    'GET hosting-providers' => ADMINISTRATORS,
    'GET hosting-providers/data' => ADMINISTRATORS,
    'GET hosting-providers/create' => ADMINISTRATORS,
    'POST hosting-providers' => ADMINISTRATORS,
    'GET hosting-providers/{hosting_provider}/edit' => ADMINISTRATORS,
    'PUT hosting-providers/{hosting_provider}' => ADMINISTRATORS,
    'GET hosting/configuration' => ADMINISTRATORS,
    'PUT hosting/configuration/{server}/standby' => ADMINISTRATORS,

    'GET users' => ADMINISTRATORS,
    'GET users/data' => ADMINISTRATORS,
    'GET users/create' => ADMINISTRATORS,
    'POST users' => ADMINISTRATORS,
    'GET users/{user}/edit' => ADMINISTRATORS,
    'PUT users/{user}' => ADMINISTRATORS,
    'POST users/{user}/deactivate' => ADMINISTRATORS,
    'POST users/{user}/reactivate' => ADMINISTRATORS,
    'POST users/{user}/invitation' => ADMINISTRATORS,
];

/** Open without a signed-in user: sign-in, invitation, and calls that prove who they are. */
const PUBLIC_ROUTES = [
    'GET login', 'POST login',
    'GET forgot-password', 'POST forgot-password',
    'GET reset-password/{token}', 'POST reset-password',
    'GET invitation/{user}', 'POST invitation/{user}',
    'POST webhooks/grafana',
    'GET up',
    // The framework's private files: a signed address.
    'GET storage/{path}', 'PUT storage/{path}',
];

/** Fortify's « confirm your password »: no page of the application leads to it, and it has none. */
const ROUTE_WITHOUT_PAGE = 'GET user/confirm-password';

/** Development tools, absent from the production image. */
const TOOL_PREFIXES = ['_boost/', '_inertia/'];

beforeEach(function (): void {
    Queue::fake();
    Notification::fake();
    $this->app->instance(GitHubCredentials::class, new FakeGitHubCredentials);
    $this->app->instance(HostResolver::class, new FakeHostResolver);
    $this->app->instance(PortProbe::class, new FakePortProbe);
    MockClient::global(['*' => MockResponse::make(['message' => 'Down'], 503)]);
    config(['services.github.owner' => 'example', 'demos.domain' => 'example.com']);
});

afterEach(fn () => MockClient::destroyGlobal());

/**
 * The application's routes, by « METHOD address ».
 *
 * @return array<string, Route>
 */
function applicationRoutes(): array
{
    $routes = [];

    foreach (Router::getRoutes()->getRoutes() as $route) {
        if (Str::startsWith($route->uri(), TOOL_PREFIXES)) {
            continue;
        }

        $methods = array_diff($route->methods(), ['HEAD']);
        foreach (count($methods) > 4 ? ['ANY'] : $methods as $method) {
            $routes["{$method} {$route->uri()}"] = $route;
        }
    }

    return $routes;
}

/**
 * The address of a line, on a record in the state where the action is offered:
 * a refusal can then only come from the role.
 */
function addressOf(string $line): string
{
    $uri = Str::after($line, ' ');

    $record = fn (string $name): int|string => match ($name) {
        'slug' => Str::after(ClientSnapshot::factory()->create(['repository' => 'suitecrm-client-acme'])->repository, 'suitecrm-client-'),
        'demo' => (match ($line) {
            'POST demos/{demo}/retry' => Demo::factory()->failed()->create(),
            'DELETE demos/{demo}/listing' => Demo::factory()->missing()->create(),
            'POST demos/{demo}/extensions/retry' => Demo::factory()->ready()->create(['failure' => DemoFailure::Extensions, 'pending_extensions' => ['pwa']]),
            default => Demo::factory()->ready()->create(['mailpit_password' => 'abcd-efgh-jkmn-pqrs']),
        })->id,
        'client' => Client::factory()->create(['step' => ClientStep::Repository, 'failure' => 'GitHub is down'])->id,
        'move' => ClientMove::factory()->done()->create()->id,
        'retirement' => ClientRetirement::factory()->create()->id,
        'extension' => Extension::factory()->create()->id,
        'server' => Server::factory()->create()->id,
        'hosting_provider' => HostingProvider::factory()->create()->id,
        'user' => (match ($line) {
            'POST users/{user}/reactivate' => User::factory()->create(['deactivated_at' => now()]),
            'POST users/{user}/invitation' => User::factory()->invited()->create(),
            default => User::factory()->create(),
        })->id,
        default => throw new LogicException("No record for {{$name}}: add it here."),
    };

    return '/'.ltrim((string) preg_replace_callback('/\{(\w+)\}/', fn (array $match): string => (string) $record($match[1]), $uri), '/');
}

/**
 * Ask for a line of the matrix, then put the database back as it was.
 *
 * @return array{status: int, location: string|null}
 */
function ask(string $line): array
{
    $method = Str::before($line, ' ');
    DB::beginTransaction();

    try {
        $response = test()->call($method === 'ANY' ? 'GET' : $method, addressOf($line), server: ['HTTP_ACCEPT' => 'text/html']);

        return ['status' => $response->getStatusCode(), 'location' => $response->headers->get('Location')];
    } finally {
        DB::rollBack();
    }
}

it('knows every address of the application', function (): void {
    $known = [...array_keys(ROUTE_ACCESS), ...PUBLIC_ROUTES];
    $actual = array_keys(applicationRoutes());

    expect(array_values(array_diff($actual, $known)))->toBe([], 'Routes without a line in ROUTE_ACCESS')
        ->and(array_values(array_diff($known, $actual)))->toBe([], 'Lines without a route');
});

it('asks for a signed-in user everywhere else than the public addresses', function (): void {
    foreach (applicationRoutes() as $line => $route) {
        $signedIn = collect($route->gatherMiddleware())->contains(fn (mixed $middleware): bool => is_string($middleware) && Str::startsWith($middleware, 'auth'));

        expect($signedIn)->toBe(! in_array($line, PUBLIC_ROUTES, true), $line);
    }
});

it('opens to each role its addresses, and refuses the others', function (RoleName $role): void {
    $wrong = [];

    foreach (ROUTE_ACCESS as $line => $allowed) {
        // Signed in again each time: one of the lines signs out.
        $this->actingAs(User::factory()->withRole($role)->create());
        ['status' => $status, 'location' => $location] = ask($line);

        $isRight = in_array($role, $allowed, true)
            ? ($status < 400 && $location !== route('login')) || $line === ROUTE_WITHOUT_PAGE
            : $status === 403;

        if (! $isRight) {
            $wrong[$line] = "{$status} {$location}";
        }
    }

    expect($wrong)->toBe([]);
})->with(RoleName::cases());
