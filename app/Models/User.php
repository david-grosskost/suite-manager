<?php

namespace App\Models;

use App\Enums\RoleName;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\URL;
use Laratrust\Contracts\LaratrustUser;
use Laratrust\Traits\HasRolesAndPermissions;

/**
 * @property int $id
 * @property string $name
 * @property string $email
 * @property string|null $password null until the invitation is accepted
 * @property Carbon|null $email_verified_at
 * @property Carbon|null $last_login_at
 * @property Carbon|null $deactivated_at
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
#[Fillable(['name', 'email', 'password'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable implements LaratrustUser
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, HasRolesAndPermissions, Notifiable;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'last_login_at' => 'datetime',
            'deactivated_at' => 'datetime',
            'password' => 'hashed',
        ];
    }

    /**
     * Whether the account may sign in (not deactivated by an administrator).
     */
    public function isActive(): bool
    {
        return $this->deactivated_at === null;
    }

    /**
     * Whether the person has not chosen a password yet (invitation not accepted).
     */
    public function hasPendingInvitation(): bool
    {
        return $this->password === null;
    }

    /**
     * The user's role (each user has exactly one).
     */
    public function role(): ?RoleName
    {
        $roleName = $this->roles->first()?->getAttribute('name');

        return is_string($roleName) ? RoleName::tryFrom($roleName) : null;
    }

    /**
     * The signed link where an invited person chooses their password.
     */
    public function invitationUrl(): string
    {
        return URL::temporarySignedRoute(
            'invitation.show',
            now()->addMinutes(config()->integer('auth.invitations.expire')),
            ['user' => $this->id],
        );
    }
}
