<?php

use App\Actions\Servers\CheckServerReachability;
use App\Enums\PermissionName;
use App\Enums\PortAnswer;
use App\Models\Server;
use App\Models\User;
use App\Support\Network\PortProbe;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Carbon;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Fakes\FakePortProbe;

beforeEach(function (): void {
    $this->server = Server::factory()->create(['name' => 'vps-one', 'host' => 'vps-one.example.com']);
});

/**
 * Every knock answered as given (per host, or the same for all).
 *
 * @param  array<string, PortAnswer>  $answers
 */
function fakeProbe(PortAnswer $default = PortAnswer::Open, array $answers = []): FakePortProbe
{
    $probe = new FakePortProbe($default, $answers);
    app()->instance(PortProbe::class, $probe);

    return $probe;
}

describe('check', function (): void {
    it('records a server that answers on its SSH port, without waiting more than 5 seconds', function (): void {
        $probe = fakeProbe(PortAnswer::Open);

        $answer = app(CheckServerReachability::class)->handle($this->server);

        expect($answer)->toBe(PortAnswer::Open)
            ->and($probe->knocks)->toBe([['host' => 'vps-one.example.com', 'port' => 22, 'timeout' => 5.0]])
            ->and($this->server->refresh()->reachable)->toBeTrue()
            ->and($this->server->reachability_checked_at?->isToday())->toBeTrue()
            ->and($this->server->isUnreachable())->toBeFalse();
    });

    it('records a server that refuses the connection, or does not answer in time, as silent', function (PortAnswer $answer): void {
        fakeProbe($answer);

        expect(app(CheckServerReachability::class)->handle($this->server))->toBe($answer)
            ->and($this->server->refresh()->reachable)->toBeFalse()
            ->and($this->server->isUnreachable())->toBeTrue();
    })->with([
        'refused' => PortAnswer::Refused,
        'timed out' => PortAnswer::TimedOut,
        'unreachable' => PortAnswer::Unreachable,
    ]);

    it('keeps since when the server answers, or not, while it does not change', function (): void {
        Carbon::setTestNow('2026-12-17 10:00:00');
        fakeProbe(PortAnswer::TimedOut);
        app(CheckServerReachability::class)->handle($this->server);

        Carbon::setTestNow('2026-12-17 10:05:00');
        app(CheckServerReachability::class)->handle($this->server);

        expect($this->server->refresh()->reachability_changed_at?->format('H:i'))->toBe('10:00')
            ->and($this->server->reachability_checked_at?->format('H:i'))->toBe('10:05');

        Carbon::setTestNow('2026-12-17 10:10:00');
        fakeProbe(PortAnswer::Open);
        app(CheckServerReachability::class)->handle($this->server);

        expect($this->server->refresh()->reachable)->toBeTrue()
            ->and($this->server->reachability_changed_at?->format('H:i'))->toBe('10:10');
    });
});

describe('command', function (): void {
    it('checks every server in service, not the retired ones', function (): void {
        $silent = Server::factory()->create(['name' => 'vps-two', 'host' => 'vps-two.example.com']);
        $retired = Server::factory()->retired()->create(['host' => 'old.example.com']);
        $probe = fakeProbe(PortAnswer::Open, ['vps-two.example.com' => PortAnswer::Refused]);

        $this->artisan('servers:check-reachability')
            ->expectsTable(
                [__('servers.reachability.server'), __('servers.fields.host'), __('servers.reachability.answer')],
                [
                    ['vps-one', 'vps-one.example.com', __('servers.reachability.answers.open')],
                    ['vps-two', 'vps-two.example.com', __('servers.reachability.answers.refused')],
                ],
            )
            ->assertSuccessful();

        expect(array_column($probe->knocks, 'host'))->toBe(['vps-one.example.com', 'vps-two.example.com'])
            ->and($this->server->refresh()->reachable)->toBeTrue()
            ->and($silent->refresh()->reachable)->toBeFalse()
            ->and($retired->refresh()->reachable)->toBeNull();
    });

    it('runs every 5 minutes, in production only, never twice at once', function (): void {
        $event = collect(app(Schedule::class)->events())
            ->first(fn (Event $event): bool => str_contains((string) $event->command, 'servers:check-reachability'));

        expect($event)->not->toBeNull()
            ->and($event->expression)->toBe('*/5 * * * *')
            ->and($event->environments)->toBe(['production'])
            ->and($event->withoutOverlapping)->toBeTrue();
    });
});

describe('servers pages', function (): void {
    it('shows whether the server answers, in the list and on its page', function (): void {
        $admin = User::factory()->administrator()->create();
        $this->server->forceFill(['reachable' => false, 'reachability_checked_at' => now(), 'reachability_changed_at' => now()])->save();

        $this->actingAs($admin)->getJson(route('servers.data', ['draw' => 1, 'start' => 0, 'length' => 10, 'status' => 'active']))
            ->assertOk()
            ->assertJsonPath('data.0.reachability.reachable', false)
            ->assertJsonPath('data.0.reachability.checked_at', $this->server->reachability_checked_at?->toIso8601String());

        $this->actingAs($admin)->get(route('servers.edit', $this->server))
            ->assertInertia(fn (Assert $page) => $page
                ->where('server.reachability.reachable', false)
                ->where('server.can.check_reachability', true));
    });

    it('checks a server at once on demand', function (): void {
        fakeProbe(PortAnswer::TimedOut);
        $admin = User::factory()->administrator()->create();

        $this->actingAs($admin)->from(route('servers.edit', $this->server))
            ->post(route('servers.reachability', $this->server))
            ->assertRedirect(route('servers.edit', $this->server));

        expect($this->server->refresh()->reachable)->toBeFalse();
        $this->get(route('servers.edit', $this->server))->assertInertia(fn (Assert $page) => $page
            ->hasFlash('error', __('servers.flash.unreachable', [
                'name' => 'vps-one',
                'answer' => mb_lcfirst(__('servers.reachability.answers.timed_out')),
            ])));
    });

    it('refuses the check to people who do not manage servers, and on a retired server', function (): void {
        $probe = fakeProbe();

        $this->actingAs(User::factory()->withPermissions(PermissionName::ViewAllDemos)->create())
            ->post(route('servers.reachability', $this->server))->assertForbidden();

        $this->server->forceFill(['retired_at' => now()])->save();
        $this->actingAs(User::factory()->administrator()->create())
            ->post(route('servers.reachability', $this->server))->assertForbidden();

        expect($probe->knocks)->toBe([]);
    });
});
