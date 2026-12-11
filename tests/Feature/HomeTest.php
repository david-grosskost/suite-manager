<?php

use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

it('shows the home page to a signed-in user', function (): void {
    $this->actingAs(User::factory()->salesperson()->create())
        ->get('/')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('Home'));
});

it('sends guests to the sign-in page', function (): void {
    $this->get('/')->assertRedirect(route('login'));
});

it('answers on the health route used by the container healthcheck', function (): void {
    $this->get('/up')->assertOk();
});
