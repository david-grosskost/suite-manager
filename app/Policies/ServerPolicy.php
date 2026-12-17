<?php

namespace App\Policies;

use App\Enums\PermissionName;
use App\Models\Server;
use App\Models\User;

/**
 * Servers are managed by the people with the servers.manage permission.
 */
final class ServerPolicy
{
    /**
     * See the servers list.
     */
    public function viewAny(User $actor): bool
    {
        return $actor->hasPermission(PermissionName::ManageServers);
    }

    /**
     * Record a new server.
     */
    public function create(User $actor): bool
    {
        return $actor->hasPermission(PermissionName::ManageServers);
    }

    /**
     * Change a server's details.
     */
    public function update(User $actor, Server $server): bool
    {
        return $actor->hasPermission(PermissionName::ManageServers);
    }

    /**
     * Take a server out of service.
     */
    public function retire(User $actor, Server $server): bool
    {
        return $actor->hasPermission(PermissionName::ManageServers) && $server->isActive();
    }

    /**
     * Put a retired server back in service.
     */
    public function reactivate(User $actor, Server $server): bool
    {
        return $actor->hasPermission(PermissionName::ManageServers) && ! $server->isActive();
    }

    /**
     * Check at once that a server in service answers.
     */
    public function checkReachability(User $actor, Server $server): bool
    {
        return $actor->hasPermission(PermissionName::ManageServers) && $server->isActive();
    }
}
