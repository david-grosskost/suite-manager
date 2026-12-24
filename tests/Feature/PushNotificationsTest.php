<?php

use App\Enums\DemoStatus;
use App\Enums\PermissionName;
use App\Http\Integrations\GitHub\Auth\GitHubCredentials;
use App\Http\Integrations\GitHub\Requests\GetWorkflowRun;
use App\Http\Integrations\GitHub\Requests\ListRunJobs;
use App\Jobs\FollowDemo;
use App\Models\Demo;
use App\Models\User;
use App\Notifications\DemoFinished;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;
use Minishlink\WebPush\WebPush;
use NotificationChannels\WebPush\PushSubscription;
use NotificationChannels\WebPush\WebPushChannel;
use Saloon\Http\Faking\MockClient;
use Saloon\Http\Faking\MockResponse;
use Tests\Fakes\FakeGitHubCredentials;
use Tests\Fakes\FakeWebPush;

/*
 * Browser push notifications: a person subscribes a browser on "Mon profil",
 * and hears when a demo they created is ready or failed. The push services
 * are simulated (FakeWebPush), GitHub is a MockClient.
 */

beforeEach(function (): void {
    $this->app->instance(GitHubCredentials::class, new FakeGitHubCredentials);
    config(['services.github.owner' => 'example', 'webpush.vapid.public_key' => 'BPublicKeyForTests']);
    $this->user = User::factory()->salesperson()->create();
});

afterEach(fn () => MockClient::destroyGlobal());

/**
 * A browser's subscription, as PushSubscription.toJSON() sends it.
 *
 * @return array<string, mixed>
 */
function browserSubscription(string $endpoint = 'https://push.example.test/send/abc'): array
{
    return [
        'endpoint' => $endpoint,
        'expirationTime' => null,
        'keys' => ['p256dh' => 'BKeyOfTheBrowser', 'auth' => 'authSecret'],
        'content_encoding' => 'aes128gcm',
    ];
}

/**
 * Follows a demo's creation run to its end on GitHub.
 */
function endCreation(Demo $demo, string $conclusion): void
{
    MockClient::global([
        GetWorkflowRun::class => MockResponse::make([
            'id' => 4242, 'name' => 'Créer une démo', 'status' => 'completed', 'conclusion' => $conclusion,
            'html_url' => 'https://github.com/x', 'created_at' => '2026-12-12T09:30:00Z',
        ]),
        ListRunJobs::class => MockResponse::make(['total_count' => 0, 'jobs' => []]),
    ]);

    app()->call([(new FollowDemo($demo, 4242))->withFakeQueueInteractions(), 'handle']);
}

describe('subscriptions', function (): void {
    it('shows the card with the public key and the browsers subscribed', function (): void {
        $this->user->updatePushSubscription('https://push.example.test/send/old', 'key', 'auth');

        $this->actingAs($this->user)->get(route('profile.edit'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('push.public_key', 'BPublicKeyForTests')
                ->where('push.subscriptions', 1));
    });

    it('says when the keys are not configured', function (): void {
        config(['webpush.vapid.public_key' => null]);

        $this->actingAs($this->user)->get(route('profile.edit'))
            ->assertInertia(fn (Assert $page) => $page->where('push.public_key', null));
    });

    it('subscribes a browser, once, and unsubscribes it', function (): void {
        $this->actingAs($this->user)->postJson(route('profile.push.store'), browserSubscription())
            ->assertOk()
            ->assertJson(['message' => 'Notifications activées sur ce navigateur.', 'subscriptions' => 1]);
        $this->actingAs($this->user)->postJson(route('profile.push.store'), browserSubscription())
            ->assertJsonPath('subscriptions', 1);

        $subscription = PushSubscription::query()->sole();
        expect($subscription->public_key)->toBe('BKeyOfTheBrowser')
            ->and($subscription->auth_token)->toBe('authSecret')
            ->and($this->user->ownsPushSubscription($subscription))->toBeTrue();

        $this->actingAs($this->user)->deleteJson(route('profile.push.destroy'), ['endpoint' => 'https://push.example.test/send/abc'])
            ->assertOk()
            ->assertJson(['message' => 'Notifications désactivées sur ce navigateur.', 'subscriptions' => 0]);

        expect(PushSubscription::query()->count())->toBe(0);
    });

    it('never unsubscribes the browser of someone else', function (): void {
        $other = User::factory()->create();
        $other->updatePushSubscription('https://push.example.test/send/other', 'key', 'auth');

        $this->actingAs($this->user)->deleteJson(route('profile.push.destroy'), ['endpoint' => 'https://push.example.test/send/other'])
            ->assertOk();

        expect($other->pushSubscriptions()->count())->toBe(1);
    });

    it('refuses what is not a push subscription', function (): void {
        $this->actingAs($this->user)->postJson(route('profile.push.store'), ['endpoint' => 'http://insecure.test', 'keys' => []])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['endpoint', 'keys.p256dh', 'keys.auth']);
    });

    it('is for signed-in people', function (): void {
        $this->postJson(route('profile.push.store'), browserSubscription())->assertUnauthorized();
    });
});

describe('at the end of a demo', function (): void {
    it('tells its creator only, ready or failed', function (string $conclusion, DemoStatus $status): void {
        Notification::fake();
        $demo = Demo::factory()->for($this->user, 'creator')->create(['client_name' => 'Atelier Martin']);

        endCreation($demo, $conclusion);

        expect($demo->refresh()->status)->toBe($status);
        Notification::assertSentTo($this->user, DemoFinished::class, fn (DemoFinished $notification): bool => $notification->demo->is($demo));
        Notification::assertCount(1);
    })->with([
        ['success', DemoStatus::Ready],
        ['failure', DemoStatus::Failed],
    ]);

    it('says what happened, and opens the demo on a click', function (DemoStatus $status, string $title, string $body): void {
        $demo = Demo::factory()->for($this->user, 'creator')->create(['client_name' => 'Atelier Martin', 'status' => $status]);

        $message = (new DemoFinished($demo))->toWebPush($this->user)->toArray();

        expect($message['title'])->toBe($title)
            ->and($message['body'])->toBe($body)
            ->and($message['data'])->toBe(['url' => route('demos.show', $demo)]);
    })->with([
        [DemoStatus::Ready, 'Démo prête : Atelier Martin', 'Elle est en ligne. Transmettez ses identifiants au prospect.'],
        [DemoStatus::Failed, 'Démo en échec : Atelier Martin', 'Ouvrez sa fiche pour la relancer.'],
    ]);

    it('tells its creator when the run is lost', function (): void {
        Notification::fake();
        $demo = Demo::factory()->for($this->user, 'creator')->create();

        (new FollowDemo($demo, 4242))->failed(new RuntimeException('GitHub is down'));

        Notification::assertSentTo($this->user, DemoFinished::class);
    });

    it('says nothing while the run goes on, nor after a new password for the prospect', function (): void {
        Notification::fake();
        $demo = Demo::factory()->for($this->user, 'creator')->create(['status' => DemoStatus::Configuring]);

        endCreation($demo, 'success');

        expect($demo->refresh()->status)->toBe(DemoStatus::Ready);
        Notification::assertNothingSent();
    });

    it('says nothing to a deactivated creator', function (): void {
        Notification::fake();
        $this->user->forceFill(['deactivated_at' => now()])->save();
        $demo = Demo::factory()->for($this->user, 'creator')->create();

        endCreation($demo, 'success');

        Notification::assertNothingSent();
    });

    it('says nothing to a creator who may no longer open the demo', function (): void {
        Notification::fake();
        $creator = User::factory()->withPermissions(PermissionName::ViewClients)->create();
        $demo = Demo::factory()->for($creator, 'creator')->create();

        endCreation($demo, 'success');

        Notification::assertNothingSent();
    });

    it('sends to every browser of the creator, and forgets the one expired', function (): void {
        $this->user->updatePushSubscription('https://push.example.test/send/laptop', 'key', 'auth');
        $this->user->updatePushSubscription('https://push.example.test/send/old-phone', 'key', 'auth');
        $pushServices = new FakeWebPush(['https://push.example.test/send/old-phone' => 410]);
        $this->app->when(WebPushChannel::class)->needs(WebPush::class)->give(fn (): WebPush => $pushServices);
        $demo = Demo::factory()->for($this->user, 'creator')->create(['client_name' => 'Atelier Martin']);

        endCreation($demo, 'success');

        expect(array_column($pushServices->sent, 'endpoint'))->toBe([
            'https://push.example.test/send/laptop',
            'https://push.example.test/send/old-phone',
        ])
            ->and($pushServices->sent[0]['payload']['title'])->toBe('Démo prête : Atelier Martin')
            ->and($this->user->pushSubscriptions()->pluck('endpoint')->all())->toBe(['https://push.example.test/send/laptop']);
    });
});
