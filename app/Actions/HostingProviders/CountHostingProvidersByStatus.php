<?php

namespace App\Actions\HostingProviders;

use App\Enums\HostingProviderStatus;
use App\Models\HostingProvider;

/**
 * Number of providers in each tab of the providers list.
 */
final class CountHostingProvidersByStatus
{
    /**
     * @return array<value-of<HostingProviderStatus>, int>
     */
    public function handle(): array
    {
        $deactivated = HostingProvider::query()->whereNotNull('deactivated_at')->count();

        return [
            HostingProviderStatus::Active->value => HostingProvider::query()->count() - $deactivated,
            HostingProviderStatus::Deactivated->value => $deactivated,
        ];
    }
}
