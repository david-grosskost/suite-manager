<?php

namespace App\Http\Requests\Servers;

use App\Http\Requests\DataTableRequest;
use App\Models\HostingProvider;
use Illuminate\Validation\Rule;

/**
 * A page of the servers list: all of them, or the servers of one hosting
 * provider.
 */
final class ServerListRequest extends DataTableRequest
{
    /**
     * Name, address and provider.
     *
     * @return array<string, list<string>>
     */
    protected function sortableColumns(): array
    {
        return [
            'name' => ['name'],
            'host' => ['host'],
            // The provider's name, selected by ListServers.
            'provider' => ['hosting_provider_name'],
        ];
    }

    /**
     * The provider, if any.
     *
     * @return array<string, array<mixed>>
     */
    protected function filterRules(): array
    {
        return [
            'hosting_provider_id' => ['integer', Rule::exists(HostingProvider::class, 'id')],
        ];
    }

    /**
     * The provider whose servers are shown, or null for all of them.
     */
    public function hostingProviderId(): ?int
    {
        return $this->filled('hosting_provider_id') ? $this->integer('hosting_provider_id') : null;
    }
}
