<?php

namespace App\Actions\HostingProviders;

use App\Models\HostingProvider;

/**
 * Offers a deactivated provider again.
 */
final class ReactivateHostingProvider
{
    /**
     * Reactivate the provider.
     */
    public function handle(HostingProvider $provider): void
    {
        $provider->forceFill(['deactivated_at' => null])->save();
    }
}
