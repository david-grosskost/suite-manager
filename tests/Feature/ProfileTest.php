<?php

use App\Enums\RoleName;
use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function (): void {
    $this->user = User::factory()->salesperson()->create([
        'first_name' => 'Anne',
        'last_name' => 'Durand',
        'email' => 'anne@example.com',
        'password' => 'my-password-2026',
    ]);
});

it('shows the profile to every signed-in person, whatever the role', function (RoleName $role): void {
    $user = User::factory()->withRole($role)->create();

    $this->actingAs($user)->get(route('profile.edit'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Profile/Edit')
            ->where('user.email', $user->email)
            ->where('user.role.value', $role->value));
})->with(RoleName::cases());

it('sends guests to the sign-in page', function (): void {
    $this->get(route('profile.edit'))->assertRedirect(route('login'));
});

it('changes one\'s own first and last names only', function (): void {
    $this->actingAs($this->user)->put(route('profile.update'), [
        'first_name' => ' Annie ',
        'last_name' => 'Dupont',
        'email' => 'pirate@example.com',
        'role' => 'administrator',
    ])->assertRedirect(route('profile.edit'));

    $this->user->refresh();
    expect($this->user->name)->toBe('Annie Dupont')
        ->and($this->user->email)->toBe('anne@example.com')
        ->and($this->user->role())->toBe(RoleName::Salesperson);
});

it('requires both names', function (): void {
    $this->actingAs($this->user)->put(route('profile.update'), ['first_name' => '', 'last_name' => ''])
        ->assertSessionHasErrors(['first_name', 'last_name']);
});

it('changes the password when the current one is right', function (): void {
    $this->actingAs($this->user)->put(route('profile.password.update'), [
        'current_password' => 'my-password-2026',
        'password' => 'my-password-2027',
        'password_confirmation' => 'my-password-2027',
    ])->assertRedirect(route('profile.edit'))->assertSessionHasNoErrors();

    expect(Hash::check('my-password-2027', (string) $this->user->refresh()->password))->toBeTrue();
});

it('refuses a wrong current password or a weak new one', function (): void {
    $this->actingAs($this->user)->put(route('profile.password.update'), [
        'current_password' => 'my-password-2025',
        'password' => 'court',
        'password_confirmation' => 'autre',
    ])->assertSessionHasErrors(['current_password', 'password']);

    expect(Hash::check('my-password-2026', (string) $this->user->refresh()->password))->toBeTrue();
});
