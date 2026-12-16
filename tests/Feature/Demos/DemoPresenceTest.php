<?php

use App\Actions\Demos\CheckDemoPresence;
use App\Enums\DemoStatus;
use App\Enums\PermissionName;
use App\Models\Demo;
use App\Models\User;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function (): void {
    config(['demos.domain' => 'example.com']);
    $this->creator = User::factory()->limitedToOwnDemos()->create();
    $this->demo = Demo::factory()->ready()->for($this->creator, 'creator')->create(['slug' => 'atelier-martin']);
});

/**
 * Check the demo the given number of times.
 */
function checkPresence(Demo $demo, int $times = 1, bool $dryRun = false): void
{
    foreach (range(1, $times) as $ignored) {
        app(CheckDemoPresence::class)->handle($demo, $dryRun);
    }
}

it('keeps a demo that answers, whatever it answers', function (int $status, string $body): void {
    Http::fake(['https://demo-atelier-martin.example.com/' => Http::response($body, $status)]);
    $this->demo->update(['missed_checks' => 2]);

    checkPresence($this->demo);

    expect($this->demo->refresh()->status)->toBe(DemoStatus::Ready)->and($this->demo->missed_checks)->toBe(0);
    Http::assertSent(fn ($request): bool => $request->url() === 'https://demo-atelier-martin.example.com/');
})->with([
    'SuiteCRM' => [200, '<html>SuiteCRM</html>'],
    'a redirection' => [302, ''],
    'a server error' => [502, 'Bad Gateway'],
    'a 404 of SuiteCRM' => [404, '<html>Not found</html>'],
]);

it('marks a demo as missing after three checks in a row with no answer', function (Closure $noAnswer): void {
    Http::fake(['*' => $noAnswer]);

    checkPresence($this->demo, 2);
    expect($this->demo->refresh()->status)->toBe(DemoStatus::Ready)->and($this->demo->missed_checks)->toBe(2);

    Log::spy();
    checkPresence($this->demo);
    expect($this->demo->refresh()->status)->toBe(DemoStatus::Missing)->and($this->demo->missed_checks)->toBe(3);
    Log::shouldHaveReceived('info')->with('Demo missing', ['demo' => 'demo-atelier-martin'])->once();

    checkPresence($this->demo);
    expect($this->demo->refresh()->status)->toBe(DemoStatus::Missing)->and($this->demo->missed_checks)->toBe(3);
})->with([
    'unknown name or connection refused' => fn () => fn () => Http::failedConnection(),
    'the reverse proxy\'s 404' => fn () => fn () => Http::response("404 page not found\n", 404),
]);

it('starts counting again when the demo answers between two misses', function (): void {
    Http::fakeSequence()->pushFailedConnection()->pushFailedConnection()->push('ok')->pushFailedConnection();

    checkPresence($this->demo, 4);

    expect($this->demo->refresh()->status)->toBe(DemoStatus::Ready)->and($this->demo->missed_checks)->toBe(1);
});

it('makes a missing demo ready again once it answers', function (): void {
    Http::fake(['*' => Http::response('ok')]);
    $this->demo->update(['status' => DemoStatus::Missing, 'missed_checks' => 3]);

    checkPresence($this->demo);

    expect($this->demo->refresh()->status)->toBe(DemoStatus::Ready)->and($this->demo->missed_checks)->toBe(0);
});

it('leaves alone a demo a run started on meanwhile', function (): void {
    Http::fake(['*' => Http::failedConnection()]);
    $this->demo->update(['missed_checks' => 2]);
    $stale = $this->demo->replicate()->setRawAttributes($this->demo->getAttributes());
    $this->demo->update(['status' => DemoStatus::Deleting]);

    checkPresence($stale);

    expect($this->demo->refresh()->status)->toBe(DemoStatus::Deleting)->and($this->demo->missed_checks)->toBe(2);
});

it('checks the ready and missing demos only, and records nothing on a dry run', function (): void {
    Http::fake(['*' => Http::failedConnection()]);
    $this->demo->update(['missed_checks' => 2]);
    $missing = Demo::factory()->missing()->create(['slug' => 'boulangerie']);
    Demo::factory()->create(['slug' => 'en-creation']);
    Demo::factory()->failed()->create(['slug' => 'en-echec']);

    $this->artisan('demos:check-presence', ['--dry-run' => true])
        ->expectsTable(
            ['Démo', 'Réponse', 'Échecs de suite', 'État'],
            [
                ['demo-atelier-martin', 'Aucune (nom inconnu ou connexion impossible)', '3 / 3', 'Prête → Introuvable'],
                ['demo-boulangerie', 'Aucune (nom inconnu ou connexion impossible)', '3 / 3', 'Introuvable'],
            ],
        )
        ->expectsOutputToContain('rien d’enregistré')
        ->assertSuccessful();

    expect($this->demo->refresh()->status)->toBe(DemoStatus::Ready)->and($this->demo->missed_checks)->toBe(2);
    Http::assertSentCount(2);

    $this->artisan('demos:check-presence')->assertSuccessful();

    expect($this->demo->refresh()->status)->toBe(DemoStatus::Missing)
        ->and($missing->refresh()->status)->toBe(DemoStatus::Missing);
});

it('runs every hour, in production only', function (): void {
    $event = collect(app(Schedule::class)->events())
        ->first(fn (Event $event): bool => str_contains((string) $event->command, 'demos:check-presence'));

    expect($event)->not->toBeNull()
        ->and($event->expression)->toBe('0 * * * *')
        ->and($event->environments)->toBe(['production']);
});

it('shows a missing demo in the list and on its page, to take off the list', function (): void {
    $this->demo->update(['status' => DemoStatus::Missing]);

    $this->actingAs($this->creator)->get(route('demos.show', $this->demo))->assertInertia(fn (Assert $page) => $page
        ->where('demo.status', 'missing')
        ->where('demo.can.forget', true)
        ->where('demo.can.delete', false)
        ->where('demo.can.renew_prospect_password', false)
        ->where('demo.can.open_database', false));

    $this->getJson(route('demos.data', ['draw' => 1, 'start' => 0, 'length' => 10]))
        ->assertOk()
        ->assertJsonPath('data.0.status', 'missing')
        ->assertJsonPath('data.0.can.forget', true);
});

it('takes a missing demo off the list with its logo, without any workflow', function (): void {
    Http::fake();
    Storage::fake('public')->put('logos/a.png', 'logo');
    $this->demo->update(['status' => DemoStatus::Missing, 'logo_url' => 'https://example.com/storage/logos/a.png']);

    $this->actingAs($this->creator)->delete(route('demos.forget', $this->demo))
        ->assertRedirect(route('demos.index'));

    expect(Demo::query()->count())->toBe(0);
    Storage::disk('public')->assertMissing('logos/a.png');
    Http::assertNothingSent();
});

it('takes off the list only a missing demo, for the people who may delete it', function (): void {
    $this->actingAs($this->creator)->delete(route('demos.forget', $this->demo))->assertForbidden();

    $this->demo->update(['status' => DemoStatus::Missing]);
    $this->actingAs(User::factory()->limitedToOwnDemos()->create())->delete(route('demos.forget', $this->demo))->assertForbidden();
    $this->actingAs(User::factory()->withPermissions(PermissionName::ViewAllDemos, PermissionName::CreateDemos)->create())
        ->delete(route('demos.forget', $this->demo))->assertForbidden();

    expect(Demo::query()->count())->toBe(1);
});
