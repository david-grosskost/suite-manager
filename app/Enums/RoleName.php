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
     * What the role allows, in one sentence, shown under the choice of the role.
     */
    public function description(): string
    {
        return __('users.role_descriptions.'.$this->value);
    }

    /**
     * What the role may do: everything for the administrators, and for the
     * others each permission written here. A permission added later goes to
     * the administrators only, until someone chooses for the other roles
     * (RolePermissionsTest). The table is in docs/utilisateurs.md, « Les droits ».
     *
     * @return list<PermissionName>
     */
    public function permissions(): array
    {
        return match ($this) {
            self::Administrator => PermissionName::cases(),
            self::Support => [
                PermissionName::ViewAllDemos,
                PermissionName::CreateDemos,
                PermissionName::UpdateDemos,
                PermissionName::AddDemoExtensions,
                PermissionName::DeleteDemos,
                PermissionName::ViewDemoMailbox,
                PermissionName::OpenDemoDatabase,
                PermissionName::ViewClients,
                PermissionName::CreateClients,
                PermissionName::DeployClients,
                PermissionName::RefreshClientStaging,
                PermissionName::InstallClientExtensions,
                PermissionName::ManageClientMail,
                PermissionName::ManageClientStandby,
                PermissionName::MoveClients,
                PermissionName::ScanClients,
                PermissionName::LocalInstall,
                PermissionName::ViewMonitoring,
            ],
            self::Salesperson => [
                PermissionName::ViewAllDemos,
                PermissionName::CreateDemos,
                PermissionName::UpdateDemos,
                PermissionName::AddDemoExtensions,
                PermissionName::DeleteDemos,
                PermissionName::ViewDemoMailbox,
                PermissionName::ViewClients,
                PermissionName::CreateClients,
            ],
            self::Consultant => [
                PermissionName::ViewAllDemos,
                PermissionName::ViewClients,
                PermissionName::ViewMonitoring,
            ],
        };
    }
}
