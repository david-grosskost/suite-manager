<?php

namespace App\Enums;

/**
 * The roles of the suite-manager, seeded by RolesAndPermissionsSeeder.
 * The code checks permissions, never role names.
 */
enum RoleName: string
{
    case Administrator = 'administrator';
    case Developer = 'developer';
    case Consultant = 'consultant';
    case Salesperson = 'salesperson';

    /**
     * The role's name shown in the pages.
     */
    public function label(): string
    {
        return __('users.roles.'.$this->value);
    }

    /**
     * What the role may do.
     *
     * @return list<PermissionName>
     */
    public function permissions(): array
    {
        return match ($this) {
            self::Administrator => PermissionName::cases(),
            self::Developer, self::Consultant => [
                PermissionName::ViewAllDemos,
                PermissionName::CreateDemos,
                PermissionName::DeleteDemos,
            ],
            self::Salesperson => [
                PermissionName::ViewOwnDemos,
                PermissionName::CreateDemos,
                PermissionName::DeleteDemos,
            ],
        };
    }
}
