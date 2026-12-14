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
     * What the role may do: everything for now, whatever the role. The rights
     * of each one will be narrowed here later.
     *
     * @return list<PermissionName>
     */
    public function permissions(): array
    {
        return PermissionName::cases();
    }
}
