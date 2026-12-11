<?php

use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

it('shows the sign-in page', function (): void {
    $this->get(route('login'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Auth/Login')
            ->where('canResetPassword', true));
});

it('signs a user in and records the date', function (): void {
    $user = User::factory()->salesperson()->create();

    $this->post(route('login.store'), ['email' => $user->email, 'password' => 'password'])
        ->assertRedirect('/');

    $this->assertAuthenticatedAs($user);
    expect($user->refresh()->last_login_at)->not->toBeNull();
});

it('accepts the e-mail address in any case', function (): void {
    $user = User::factory()->create(['email' => 'anne@example.com']);

    $this->post(route('login.store'), ['email' => 'Anne@Example.com', 'password' => 'password']);

    $this->assertAuthenticatedAs($user);
});

it('refuses a wrong password', function (): void {
    $user = User::factory()->create();

    $this->post(route('login.store'), ['email' => $user->email, 'password' => 'wrong'])
        ->assertSessionHasErrors('email');

    $this->assertGuest();
});

it('refuses a deactivated account with its own message', function (): void {
    $user = User::factory()->deactivated()->create();

    $this->post(route('login.store'), ['email' => $user->email, 'password' => 'password'])
        ->assertSessionHasErrors(['email' => __('authentication.login.deactivated')]);

    $this->assertGuest();
});

it('refuses an invited account that has no password yet', function (): void {
    $user = User::factory()->invited()->create();

    $this->post(route('login.store'), ['email' => $user->email, 'password' => ''])
        ->assertSessionHasErrors();

    $this->assertGuest();
});

it('blocks sign-in after five failed attempts', function (): void {
    $user = User::factory()->create();

    foreach (range(1, 5) as $attempt) {
        $this->post(route('login.store'), ['email' => $user->email, 'password' => 'wrong']);
    }

    $this->post(route('login.store'), ['email' => $user->email, 'password' => 'password'])
        ->assertTooManyRequests();

    $this->assertGuest();
});

it('signs a user out', function (): void {
    $this->actingAs(User::factory()->create())
        ->post(route('logout'))
        ->assertRedirect('/');

    $this->assertGuest();
});

it('signs out a user deactivated while signed in', function (): void {
    $user = User::factory()->create();
    $this->actingAs($user);
    $user->forceFill(['deactivated_at' => now()])->save();

    $this->get('/')
        ->assertRedirect(route('login'))
        ->assertSessionHasErrors(['email' => __('authentication.login.deactivated')]);

    $this->assertGuest();
});

it('has no public sign-up', function (): void {
    $this->get('/register')->assertNotFound();
});
