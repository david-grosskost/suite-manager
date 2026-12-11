<?php

namespace App\Http\Requests\HostingProviders;

use App\Models\HostingProvider;

/**
 * The form adding a provider.
 */
final class StoreHostingProviderRequest extends HostingProviderRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return $this->user()?->can('create', HostingProvider::class) ?? false;
    }

    /**
     * No provider yet.
     */
    protected function editedProvider(): ?HostingProvider
    {
        return null;
    }
}
