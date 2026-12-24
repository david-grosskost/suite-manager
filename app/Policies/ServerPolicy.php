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
     * Delete a server. Only when nothing is installed on it and no other one
     * counts on it: DeleteServer checks it.
     */
    public function delete(User $actor, Server $server): bool
    {
        return $actor->hasPermission(PermissionName::ManageServers);
    }

    /**
     * Check at once that a server answers.
     */
    public function checkReachability(User $actor, Server $server): bool
    {
        return $actor->hasPermission(PermissionName::ManageServers);
    }
}
