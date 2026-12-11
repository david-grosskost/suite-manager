<?php

namespace App\Http\Requests\HostingProviders;

use App\Models\HostingProvider;

/**
 * The form renaming a provider.
 */
final class UpdateHostingProviderRequest extends HostingProviderRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        $provider = $this->editedProvider();

        return $provider !== null && ($this->user()?->can('update', $provider) ?? false);
    }

    /**
     * The provider of the route.
     */
    protected function editedProvider(): ?HostingProvider
    {
        $provider = $this->route('hosting_provider');

        return $provider instanceof HostingProvider ? $provider : null;
    }
}
