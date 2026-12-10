<?php

namespace App\Actions\HostingProviders;

use App\Models\HostingProvider;

/**
 * Stops offering a provider for new servers. The servers already rented
 * from it keep it.
 */
final class DeactivateHostingProvider
{
    /**
     * Deactivate the provider.
     */
    public function handle(HostingProvider $provider): void
    {
        if (! $provider->isActive()) {
            return;
        }

        $provider->forceFill(['deactivated_at' => now()])->save();
    }
}
