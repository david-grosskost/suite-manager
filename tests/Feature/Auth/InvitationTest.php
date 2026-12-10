<?php

use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Inertia\Testing\AssertableInertia as Assert;

it('shows the password form from a valid link', function (): void {
    $user = User::factory()->invited()->salesperson()->create();

    $this->get($user->invitationUrl())
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Auth/AcceptInvitation')
            ->where('email', $user->email));
});

it('saves the password and signs the person in', function (): void {
    $user = User::factory()->invited()->salesperson()->create();

    $this->post($user->invitationUrl(), [
        'password' => 'my-password-2026',
        'password_confirmation' => 'my-password-2026',
    ])->assertRedirect(route('home'));

    $this->assertAuthenticatedAs($user);
    $user->refresh();
    expect(Hash::check('my-password-2026', (string) $user->password))->toBeTrue()
        ->and($user->email_verified_at)->not->toBeNull();
});

it('refuses a weak password', function (): void {
    $user = User::factory()->invited()->create();

    $this->post($user->invitationUrl(), [
        'password' => 'short',
        'password_confirmation' => 'short',
    ])->assertSessionHasErrors('password');

    $this->assertGuest();
});

it('explains that an expired link no longer works', function (): void {
    $user = User::factory()->invited()->create();
    $url = $user->invitationUrl();

    $this->travel(config()->integer('auth.invitations.expire') + 1)->minutes();

    $this->get($url)->assertInertia(fn (Assert $page) => $page->component('Auth/InvitationInvalid'));
    $this->post($url, [
        'password' => 'my-password-2026',
        'password_confirmation' => 'my-password-2026',
    ])->assertForbidden();
});

it('refuses a link that was already used', function (): void {
    $user = User::factory()->create();

    $this->get($user->invitationUrl())
        ->assertInertia(fn (Assert $page) => $page->component('Auth/InvitationInvalid'));
    $this->post($user->invitationUrl(), [
        'password' => 'my-password-2026',
        'password_confirmation' => 'my-password-2026',
    ])->assertForbidden();
});

it('refuses a link whose signature was changed', function (): void {
    $invited = User::factory()->invited()->create();
    $other = User::factory()->invited()->create();
    $url = str_replace("/invitation/{$invited->id}?", "/invitation/{$other->id}?", $invited->invitationUrl());

    $this->post($url, [
        'password' => 'my-password-2026',
        'password_confirmation' => 'my-password-2026',
    ])->assertForbidden();

    expect($other->refresh()->password)->toBeNull();
});

it('refuses the link of a deactivated account', function (): void {
    $user = User::factory()->invited()->deactivated()->create();

    $this->get($user->invitationUrl())
        ->assertInertia(fn (Assert $page) => $page->component('Auth/InvitationInvalid'));
});
