<?php

namespace App\Enums;

/**
 * One permission per capability, given to roles by RoleName::permissions().
 */
enum PermissionName: string
{
    case ViewOwnDemos = 'demos.view-own';
    case ViewAllDemos = 'demos.view-all';
    case CreateDemos = 'demos.create';
    case DeleteDemos = 'demos.delete';
    /** Open a demo's phpMyAdmin, signed in (developers: administrators and support). */
    case OpenDemoDatabase = 'demos.open-database';
    case ManageServers = 'servers.manage';
    case ManageUsers = 'users.manage';
    case ManageRepositories = 'repositories.manage';
}
