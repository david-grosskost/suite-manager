<?php

namespace App\Actions\HostingProviders;

use App\Models\HostingProvider;

/**
 * Number of providers, shown in the tab of the providers list.
 */
final class CountHostingProviders
{
    /**
     * Count the providers.
     */
    public function handle(): int
    {
        return HostingProvider::query()->count();
    }
}
