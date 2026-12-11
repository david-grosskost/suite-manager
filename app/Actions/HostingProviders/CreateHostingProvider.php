<?php

namespace App\Actions\HostingProviders;

use App\Models\HostingProvider;

/**
 * Adds a provider to the list offered in the server form.
 */
final class CreateHostingProvider
{
    /**
     * Create the provider.
     */
    public function handle(string $name): HostingProvider
    {
        return HostingProvider::query()->create(['name' => $name]);
    }
}
