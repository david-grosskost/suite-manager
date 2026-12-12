<?php

use App\Models\Demo;
use App\Models\Server;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function (): void {
    $this->salesperson = User::factory()->salesperson()->create(['first_name' => 'Julie', 'last_name' => 'Bernard']);
    $this->admin = User::factory()->administrator()->create(['first_name' => 'Alice', 'last_name' => 'Zola']);
});

/**
 * A page of the demos list, as DataTable.vue asks for it.
 *
 * @param  array<string, mixed>  $parameters
 * @return array<string, mixed>
 */
function demosPage(array $parameters = []): array
{
    return ['draw' => 1, 'start' => 0, 'length' => 25, ...$parameters];
}

it('is closed to guests and to people without a role', function (): void {
    $this->get(route('demos.index'))->assertRedirect(route('login'));

    $user = User::factory()->create();
    $this->actingAs($user)->get(route('demos.index'))->assertForbidden();
    $this->actingAs($user)->getJson(route('demos.data', demosPage()))->assertForbidden();
});

it('shows salespeople their own demos, and every demo to the other roles', function (): void {
    Demo::factory()->for($this->salesperson, 'creator')->create(['client_name' => 'Mine']);
    Demo::factory()->for($this->admin, 'creator')->create(['client_name' => 'Other']);

    $this->actingAs($this->salesperson)->get(route('demos.index'))
        ->assertInertia(fn (Assert $page) => $page
            ->component('Demos/Index')
            ->where('auth.can.view_demos', true)
            ->where('inProgress', 1));
    $this->getJson(route('demos.data', demosPage()))
        ->assertJsonPath('recordsTotal', 1)
        ->assertJsonPath('data.0.client_name', 'Mine');
    // Searching does not reach the demos of others.
    $this->getJson(route('demos.data', demosPage(['search' => 'Other'])))->assertJsonPath('recordsFiltered', 0);

    $this->actingAs($this->admin)->get(route('demos.index'))
        ->assertInertia(fn (Assert $page) => $page->where('inProgress', 2));
    $this->getJson(route('demos.data', demosPage()))->assertJsonPath('recordsTotal', 2);
});

it('counts only the demos being created or deleted', function (): void {
    Demo::factory()->create();
    Demo::factory()->deleting()->create();
    Demo::factory()->failed()->create();

    $this->actingAs($this->admin)->get(route('demos.index'))
        ->assertInertia(fn (Assert $page) => $page->where('inProgress', 2));
});

it('searches the client, the server and the creator', function (string $words): void {
    Demo::factory()->for($this->salesperson, 'creator')
        ->for(Server::factory()->state(['name' => 'vps-one']))
        ->create(['client_name' => 'Atelier Martin', 'slug' => 'atelier-martin']);
    Demo::factory()->for($this->admin, 'creator')
        ->for(Server::factory()->state(['name' => 'vps-two']))
        ->create(['client_name' => 'Garage', 'slug' => 'garage']);

    $this->actingAs($this->admin)->getJson(route('demos.data', demosPage(['search' => $words])))
        ->assertJsonPath('recordsTotal', 2)
        ->assertJsonPath('recordsFiltered', 1)
        ->assertJsonPath('data.0.client_name', 'Atelier Martin');
})->with(['martin', 'atelier-martin', 'vps-one', 'julie bernard']);

it('sorts on each column', function (string $column): void {
    Demo::factory()->for($this->salesperson, 'creator')
        ->for(Server::factory()->state(['name' => 'vps-a']))
        ->create(['client_name' => 'A', 'created_at' => now()->subDay()]);
    Demo::factory()->failed()->for($this->admin, 'creator')
        ->for(Server::factory()->state(['name' => 'vps-b']))
        ->create(['client_name' => 'B']);

    $first = fn (string $direction) => $this->actingAs($this->admin)
        ->getJson(route('demos.data', demosPage(['order' => [['column' => $column, 'dir' => $direction]]])))
        ->assertOk()
        ->json('data.0.client_name');

    expect($first('asc'))->toBe('A')->and($first('desc'))->toBe('B');
})->with(['created_at', 'client', 'server', 'created_by', 'status']);
