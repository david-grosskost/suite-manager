<?php

namespace App\Actions\HostingProviders;

use App\Models\HostingProvider;

/**
 * Renames a provider; its servers follow.
 */
final class UpdateHostingProvider
{
    /**
     * Save the new name.
     */
    public function handle(HostingProvider $provider, string $name): void
    {
        $provider->update(['name' => $name]);
    }
}
