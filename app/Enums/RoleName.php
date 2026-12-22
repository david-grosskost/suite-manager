<?php

namespace App\Enums;

/**
 * The roles (user groups) of the suite-manager, seeded by
 * RolesAndPermissionsSeeder. The code checks permissions, never role names.
 */
enum RoleName: string
{
    case Administrator = 'administrator';
    case Salesperson = 'salesperson';
    case Consultant = 'consultant';
    case Support = 'support';

    /**
     * The role's name shown in the pages.
     */
    public function label(): string
    {
        return __('users.roles.'.$this->value);
    }

    /**
     * What the role may do: everything for now, except the GitHub settings of
     * the repositories, « Retirer le client » and « Abandonner »
     * (administrators only) and a demo's database
     * (administrators and support: the developers). The rights of each one
     * will be narrowed here later.
     *
     * @return list<PermissionName>
     */
    public function permissions(): array
    {
        if ($this === self::Administrator) {
            return PermissionName::cases();
        }

        return array_values(array_filter(
            PermissionName::cases(),
            fn (PermissionName $permission): bool => match ($permission) {
                PermissionName::ManageRepositories, PermissionName::RetireClients, PermissionName::AbandonClientOperations => false,
                PermissionName::OpenDemoDatabase => $this === self::Support,
                default => true,
            },
        ));
    }
}
