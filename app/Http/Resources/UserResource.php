<?php

namespace App\Http\Resources;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin User
 */
final class UserResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array{
     *     id: int,
     *     first_name: string,
     *     last_name: string,
     *     name: string,
     *     email: string,
     *     role: array{value: string, label: string}|null,
     *     is_active: bool,
     *     has_pending_invitation: bool,
     *     last_login_at: string|null,
     *     last_login_timestamp: int,
     *     can: array{update: bool, change_role: bool, deactivate: bool, reactivate: bool, resend_invitation: bool},
     * }
     */
    public function toArray(Request $request): array
    {
        $role = $this->role();
        $actor = $request->user();

        return [
            'id' => $this->id,
            'first_name' => $this->first_name,
            'last_name' => $this->last_name,
            'name' => $this->name,
            'email' => $this->email,
            'role' => $role === null ? null : ['value' => $role->value, 'label' => $role->label()],
            'is_active' => $this->isActive(),
            'has_pending_invitation' => $this->hasPendingInvitation(),
            'last_login_at' => $this->last_login_at
                ?->copy()
                ->setTimezone(config()->string('app.display_timezone'))
                ->format('d/m/Y H:i'),
            // Sorting key of the date above (0: never signed in).
            'last_login_timestamp' => $this->last_login_at?->getTimestamp() ?? 0,
            'can' => [
                'update' => $actor?->can('update', $this->resource) ?? false,
                'change_role' => $actor?->can('changeRole', $this->resource) ?? false,
                'deactivate' => $actor?->can('deactivate', $this->resource) ?? false,
                'reactivate' => $actor?->can('reactivate', $this->resource) ?? false,
                'resend_invitation' => $actor?->can('resendInvitation', $this->resource) ?? false,
            ],
        ];
    }
}
