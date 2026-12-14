<?php

use App\Enums\RoleName;
use App\Models\User;
use App\Notifications\UserInvited;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function (): void {
    $this->admin = User::factory()->administrator()->create(['first_name' => 'Alice', 'last_name' => 'Admin', 'email' => 'alice@example.com']);
});

describe('access', function (): void {
    it('is refused to people without the users.manage permission', function (): void {
        $user = User::factory()->limitedToOwnDemos()->create();

        $this->actingAs($user)->get(route('users.index'))->assertForbidden();
        $this->actingAs($user)->post(route('users.store'), [
            'first_name' => 'Bob', 'last_name' => 'Martin', 'email' => 'bob@example.com', 'role' => 'administrator',
        ])->assertForbidden();
        $this->actingAs($user)->post(route('users.deactivate', $this->admin))->assertForbidden();
    });

    it('sends guests to the sign-in page', function (): void {
        $this->get(route('users.index'))->assertRedirect(route('login'));
    });

    it('shows the Administration menu only to the people who may use it', function (): void {
        $this->actingAs($this->admin)->get('/')
            ->assertInertia(fn (Assert $page) => $page->where('auth.can.manage_users', true));

        $this->actingAs(User::factory()->limitedToOwnDemos()->create())->get('/')
            ->assertInertia(fn (Assert $page) => $page->where('auth.can.manage_users', false));
    });
});

/**
 * A page of the users list, as DataTable.vue asks for it.
 *
 * @param  array<string, mixed>  $parameters
 * @return array<string, mixed>
 */
function usersPage(array $parameters = []): array
{
    return ['draw' => 1, 'start' => 0, 'length' => 25, 'status' => 'active', ...$parameters];
}

describe('list', function (): void {
    it('gives the page the number of users in each tab', function (): void {
        User::factory()->salesperson()->create();
        User::factory()->invited()->create();
        User::factory()->deactivated()->create();

        $this->actingAs($this->admin)->get(route('users.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Users/Index')
                ->where('counts', ['active' => 3, 'deactivated' => 1])
                ->missing('users'));
    });

    it('answers one page of the active users, sorted by name, with their role and rights', function (): void {
        User::factory()->salesperson()->create(['first_name' => 'Bruno', 'last_name' => 'Commercial']);
        User::factory()->invited()->salesperson()->create(['first_name' => 'Chloé', 'last_name' => 'Invitée']);
        User::factory()->deactivated()->create();

        $this->actingAs($this->admin)->getJson(route('users.data', usersPage(['draw' => 7])))
            ->assertOk()
            ->assertJsonPath('draw', 7)
            ->assertJsonPath('recordsTotal', 3)
            ->assertJsonPath('recordsFiltered', 3)
            ->assertJsonCount(3, 'data')
            ->assertJsonPath('data.0.name', 'Alice Admin')
            ->assertJsonPath('data.0.can.deactivate', false)
            ->assertJsonPath('data.1.role.label', 'Commercial')
            ->assertJsonPath('data.2.has_pending_invitation', true)
            ->assertJsonPath('data.2.can.resend_invitation', true)
            ->assertJsonPath('data.2.last_login_at', null);
    });

    it('answers the deactivated users in their own tab', function (): void {
        User::factory()->deactivated()->create(['first_name' => 'Zoé', 'last_name' => 'Partie']);

        $this->actingAs($this->admin)->getJson(route('users.data', usersPage(['status' => 'deactivated'])))
            ->assertJsonPath('recordsTotal', 1)
            ->assertJsonPath('data.0.name', 'Zoé Partie')
            ->assertJsonPath('data.0.is_active', false)
            ->assertJsonPath('data.0.can.reactivate', true);
    });

    it('cuts the list into pages', function (): void {
        User::factory()->count(30)->create();

        $this->actingAs($this->admin)->getJson(route('users.data', usersPage(['start' => 25, 'length' => 10])))
            ->assertJsonPath('recordsTotal', 31)
            ->assertJsonCount(6, 'data');
    });

    it('searches every word in the names, e-mail address and role', function (): void {
        User::factory()->salesperson()->create(['first_name' => 'Anne', 'last_name' => 'Durand', 'email' => 'anne@example.com']);
        User::factory()->withRole(RoleName::Support)->create(['first_name' => 'Anne', 'last_name' => 'Martin', 'email' => 'am@example.com']);
        User::factory()->salesperson()->create(['first_name' => 'Paul', 'last_name' => 'Durand', 'email' => 'pd@example.com']);

        $search = fn (string $words) => $this->actingAs($this->admin)
            ->getJson(route('users.data', usersPage(['search' => $words])));

        $search('durand anne')->assertJsonPath('recordsTotal', 4)->assertJsonPath('recordsFiltered', 1)
            ->assertJsonPath('data.0.email', 'anne@example.com');
        $search('commercial')->assertJsonPath('recordsFiltered', 2);
        $search('anne support')->assertJsonPath('recordsFiltered', 1)->assertJsonPath('data.0.name', 'Anne Martin');
        $search('100%')->assertJsonPath('recordsFiltered', 0);
    });

    it('sorts the names as they are shown: first name, then last name', function (): void {
        User::factory()->create(['first_name' => 'Zoé', 'last_name' => 'Aubert']);
        User::factory()->create(['first_name' => 'Bruno', 'last_name' => 'Zola']);
        User::factory()->create(['first_name' => 'Bruno', 'last_name' => 'Martin']);

        $this->actingAs($this->admin)
            ->getJson(route('users.data', usersPage(['order' => [['column' => 'name', 'dir' => 'asc']]])))
            ->assertJsonPath('data.*.name', ['Alice Admin', 'Bruno Martin', 'Bruno Zola', 'Zoé Aubert']);
    });

    it('sorts by the column asked, never by one it does not know', function (): void {
        User::factory()->create(['first_name' => 'Zoé', 'last_name' => 'Zola', 'email' => 'a@example.com']);

        $this->actingAs($this->admin)
            ->getJson(route('users.data', usersPage(['order' => [['column' => 'email', 'dir' => 'asc']]])))
            ->assertJsonPath('data.0.name', 'Zoé Zola');

        $this->actingAs($this->admin)
            ->getJson(route('users.data', usersPage(['order' => [['column' => 'password', 'dir' => 'asc']]])))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('order.0.column');
    });

    it('refuses pages of more than 100 rows and unknown tabs', function (): void {
        $this->actingAs($this->admin)->getJson(route('users.data', usersPage(['length' => 1000, 'status' => 'all'])))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['length', 'status']);
    });

    it('is refused to people without the users.manage permission', function (): void {
        $this->actingAs(User::factory()->limitedToOwnDemos()->create())
            ->getJson(route('users.data', usersPage()))
            ->assertForbidden();
    });

    it('gives the last sign-in in Paris time and sorts on it', function (): void {
        $this->travelTo('2026-07-14 08:30:00');
        User::factory()->create(['first_name' => 'Zoé', 'last_name' => 'Zola', 'last_login_at' => now()]);

        $this->actingAs($this->admin)
            ->getJson(route('users.data', usersPage(['order' => [['column' => 'last_login_at', 'dir' => 'desc']]])))
            ->assertJsonPath('data.0.last_login_at', '14/07/2026 10:30');
    });
});

describe('invitation', function (): void {
    it('creates the account and sends the invitation', function (): void {
        Notification::fake();

        $this->actingAs($this->admin)->post(route('users.store'), [
            'first_name' => 'Bruno',
            'last_name' => 'Commercial',
            'email' => 'Bruno@Example.com',
            'role' => 'salesperson',
        ])->assertRedirect(route('users.index'));

        $user = User::query()->where('email', 'bruno@example.com')->firstOrFail();
        expect($user->role())->toBe(RoleName::Salesperson)
            ->and($user->hasPendingInvitation())->toBeTrue();
        Notification::assertSentTo($user, UserInvited::class);
    });

    it('validates the form', function (): void {
        $this->actingAs($this->admin)->post(route('users.store'), [
            'first_name' => '',
            'last_name' => '',
            'email' => $this->admin->email,
            'role' => 'superuser',
        ])->assertSessionHasErrors(['first_name', 'last_name', 'email', 'role']);
    });

    it('sends the invitation again while the password is not chosen', function (): void {
        Notification::fake();
        $invited = User::factory()->invited()->create();
        $active = User::factory()->create();

        $this->actingAs($this->admin)->post(route('users.invitation.resend', $invited))->assertRedirect();
        $this->actingAs($this->admin)->post(route('users.invitation.resend', $active))->assertForbidden();

        Notification::assertSentTo($invited, UserInvited::class);
        Notification::assertNotSentTo($active, UserInvited::class);
    });

    it('puts the signed link in the e-mail', function (): void {
        $user = User::factory()->invited()->create();

        $mail = (new UserInvited)->toMail($user);

        expect($mail->actionUrl)->toContain("/invitation/{$user->id}?expires=")
            ->and($mail->actionUrl)->toContain('signature=');
    });
});

describe('edit', function (): void {
    it('changes the first and last names, e-mail address and role', function (): void {
        $user = User::factory()->salesperson()->create();

        $this->actingAs($this->admin)->get(route('users.edit', $user))
            ->assertInertia(fn (Assert $page) => $page
                ->component('Users/Edit')
                ->where('user.can.change_role', true));

        $this->actingAs($this->admin)->put(route('users.update', $user), [
            'first_name' => 'Nouveau',
            'last_name' => 'Nom',
            'email' => 'nouveau@example.com',
            'role' => 'support',
        ])->assertRedirect(route('users.index'));

        $user->refresh();
        expect($user->first_name)->toBe('Nouveau')
            ->and($user->last_name)->toBe('Nom')
            ->and($user->name)->toBe('Nouveau Nom')
            ->and($user->email)->toBe('nouveau@example.com')
            ->and($user->role())->toBe(RoleName::Support)
            ->and($user->roles)->toHaveCount(1);
    });

    it('keeps one\'s own role', function (): void {
        $this->actingAs($this->admin)->put(route('users.update', $this->admin), [
            'first_name' => 'Alicia',
            'last_name' => 'Admin',
            'email' => $this->admin->email,
            'role' => 'salesperson',
        ])->assertSessionHasErrors(['role' => __('users.errors.own_role')]);

        expect($this->admin->refresh()->role())->toBe(RoleName::Administrator);
    });

    it('lets one change one\'s own name', function (): void {
        $this->actingAs($this->admin)->put(route('users.update', $this->admin), [
            'first_name' => 'Alicia',
            'last_name' => 'Admin',
            'email' => $this->admin->email,
            'role' => 'administrator',
        ])->assertSessionHasNoErrors();

        expect($this->admin->refresh()->name)->toBe('Alicia Admin');
    });
});

describe('deactivation', function (): void {
    it('deactivates and reactivates an account', function (): void {
        $user = User::factory()->salesperson()->create();

        $this->actingAs($this->admin)->post(route('users.deactivate', $user))->assertRedirect();
        expect($user->refresh()->isActive())->toBeFalse();

        $this->actingAs($this->admin)->post(route('users.reactivate', $user))->assertRedirect();
        expect($user->refresh()->isActive())->toBeTrue();
    });

    it('never deactivates one\'s own account', function (): void {
        $this->actingAs($this->admin)->post(route('users.deactivate', $this->admin))->assertForbidden();

        expect($this->admin->refresh()->isActive())->toBeTrue();
    });

    it('keeps the account in the database', function (): void {
        $user = User::factory()->create();

        $this->actingAs($this->admin)->post(route('users.deactivate', $user));

        $this->assertModelExists($user);
    });
});
