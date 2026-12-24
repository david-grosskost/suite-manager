<?php

namespace App\Models;

use App\Enums\PermissionName;
use App\Enums\RoleName;
use App\Notifications\ResetPasswordLink;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\URL;
use Laratrust\Contracts\LaratrustUser;
use Laratrust\Traits\HasRolesAndPermissions;
use NotificationChannels\WebPush\HasPushSubscriptions;
use NotificationChannels\WebPush\PushSubscription;

/**
 * @property int $id
 * @property string $first_name
 * @property string $last_name
 * @property-read string $name first and last name, as shown in the pages
 * @property string $email
 * @property string|null $password null until the invitation is accepted
 * @property Carbon|null $email_verified_at
 * @property Carbon|null $last_login_at
 * @property Carbon|null $deactivated_at
 * @property Carbon $created_at
 * @property Carbon $updated_at
 * @property-read Collection<int, PushSubscription> $pushSubscriptions the browsers that receive push notifications
 */
#[Fillable(['first_name', 'last_name', 'email', 'password'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable implements LaratrustUser
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, HasPushSubscriptions, HasRolesAndPermissions, Notifiable;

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
     * The first and last name, as shown in the pages and e-mails.
     *
     * @return Attribute<string, never>
     */
    protected function name(): Attribute
    {
        return Attribute::get(fn (): string => trim("{$this->first_name} {$this->last_name}"));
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
     * The people to alert by a push notification: active, subscribed, chosen
     * for it (alerts.receive), and allowed to open the page it leads to.
     *
     * @param  Builder<User>  $query
     */
    #[Scope]
    protected function toAlert(Builder $query, PermissionName $page): void
    {
        $query->whereNull('deactivated_at')
            ->whereHas('pushSubscriptions')
            ->whereHasPermission(PermissionName::ReceiveAlerts)
            ->whereHasPermission($page);
    }

    /**
     * Send the « forgotten password » e-mail: in French, and queued.
     *
     * @param  string  $token
     */
    public function sendPasswordResetNotification($token): void
    {
        $this->notify(new ResetPasswordLink($token));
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
