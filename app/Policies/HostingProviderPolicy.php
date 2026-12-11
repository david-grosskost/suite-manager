<?php

namespace App\Policies;

use App\Enums\PermissionName;
use App\Models\HostingProvider;
use App\Models\User;

/**
 * Hosting providers go with the servers: the servers.manage permission.
 */
final class HostingProviderPolicy
{
    /**
     * See the providers list.
     */
    public function viewAny(User $actor): bool
    {
        return $actor->hasPermission(PermissionName::ManageServers);
    }

    /**
     * Add a provider.
     */
    public function create(User $actor): bool
    {
        return $actor->hasPermission(PermissionName::ManageServers);
    }

    /**
     * Rename a provider.
     */
    public function update(User $actor, HostingProvider $provider): bool
    {
        return $actor->hasPermission(PermissionName::ManageServers);
    }

    /**
     * Stop offering a provider.
     */
    public function deactivate(User $actor, HostingProvider $provider): bool
    {
        return $actor->hasPermission(PermissionName::ManageServers) && $provider->isActive();
    }

    /**
     * Offer a deactivated provider again.
     */
    public function reactivate(User $actor, HostingProvider $provider): bool
    {
        return $actor->hasPermission(PermissionName::ManageServers) && ! $provider->isActive();
    }
}
