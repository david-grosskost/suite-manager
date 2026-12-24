<?php

namespace App\Http\Controllers;

use App\Actions\Users\CountUsersByStatus;
use App\Actions\Users\DeactivateUser;
use App\Actions\Users\InviteUser;
use App\Actions\Users\ListUsers;
use App\Actions\Users\ReactivateUser;
use App\Actions\Users\ResendInvitation;
use App\Actions\Users\UpdateUser;
use App\Enums\RoleName;
use App\Http\Requests\Users\StoreUserRequest;
use App\Http\Requests\Users\UpdateUserRequest;
use App\Http\Requests\Users\UserListRequest;
use App\Http\Resources\UserResource;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * User management, for people with the users.manage permission.
 */
final class UserController extends Controller
{
    /**
     * The users list page: its rows come from data(), page by page.
     */
    public function index(CountUsersByStatus $countUsers): Response
    {
        Gate::authorize('viewAny', User::class);

        return Inertia::render('Users/Index', [
            'counts' => $countUsers->handle(),
        ]);
    }

    /**
     * One page of the users list (DataTables, sorted and searched on the server).
     */
    public function data(UserListRequest $request, ListUsers $listUsers): JsonResponse
    {
        Gate::authorize('viewAny', User::class);

        $list = $listUsers->handle(
            $request->status(),
            $request->searchWords(),
            $request->orderings(),
            $request->offset(),
            $request->limit(),
        );

        return $request->respond($list['total'], $list['filtered'], UserResource::collection($list['users']));
    }

    /**
     * The invitation form.
     */
    public function create(): Response
    {
        Gate::authorize('create', User::class);

        return Inertia::render('Users/Create', [
            'roles' => $this->roleOptions(),
        ]);
    }

    /**
     * Create the account and send the invitation.
     */
    public function store(StoreUserRequest $request, InviteUser $inviteUser): RedirectResponse
    {
        $user = $inviteUser->handle(
            $request->string('first_name')->trim()->toString(),
            $request->string('last_name')->trim()->toString(),
            $request->string('email')->toString(),
            $request->role(),
        );

        Inertia::flash('success', __('users.flash.invited', ['email' => $user->email]));

        return to_route('users.index');
    }

    /**
     * The edit form.
     */
    public function edit(User $user): Response
    {
        Gate::authorize('update', $user);

        return Inertia::render('Users/Edit', [
            'user' => new UserResource($user->load('roles')),
            'roles' => $this->roleOptions(),
        ]);
    }

    /**
     * Save the first name, last name, e-mail address and role.
     */
    public function update(UpdateUserRequest $request, User $user, UpdateUser $updateUser): RedirectResponse
    {
        $updateUser->handle(
            $user,
            $request->string('first_name')->trim()->toString(),
            $request->string('last_name')->trim()->toString(),
            $request->string('email')->toString(),
            $request->role(),
        );

        Inertia::flash('success', __('users.flash.updated', ['name' => $user->name]));

        return to_route('users.index');
    }

    /**
     * Take the user's access away.
     */
    public function deactivate(User $user, DeactivateUser $deactivateUser): RedirectResponse
    {
        Gate::authorize('deactivate', $user);

        $deactivateUser->handle($user);

        Inertia::flash('success', __('users.flash.deactivated', ['name' => $user->name]));

        return back();
    }

    /**
     * Give the user their access back.
     */
    public function reactivate(User $user, ReactivateUser $reactivateUser): RedirectResponse
    {
        Gate::authorize('reactivate', $user);

        $reactivateUser->handle($user);

        Inertia::flash('success', __('users.flash.reactivated', ['name' => $user->name]));

        return back();
    }

    /**
     * Send a new invitation link.
     */
    public function resendInvitation(User $user, ResendInvitation $resendInvitation): RedirectResponse
    {
        Gate::authorize('resendInvitation', $user);

        $resendInvitation->handle($user);

        Inertia::flash('success', __('users.flash.invitation_resent', ['email' => $user->email]));

        return back();
    }

    /**
     * The roles offered in the forms.
     *
     * @return list<array{value: string, label: string, description: string}>
     */
    private function roleOptions(): array
    {
        return array_map(
            fn (RoleName $role): array => ['value' => $role->value, 'label' => $role->label(), 'description' => $role->description()],
            RoleName::cases(),
        );
    }
}
