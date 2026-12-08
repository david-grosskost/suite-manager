<?php

use Inertia\Testing\AssertableInertia as Assert;

it('shows the home page', function (): void {
    $this->get('/')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('Home'));
});

it('answers on the health route used by the container healthcheck', function (): void {
    $this->get('/up')->assertOk();
});
