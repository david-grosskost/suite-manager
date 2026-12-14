<?php

namespace App\Http\Requests\Servers;

use App\Enums\ServerStatus;
use App\Http\Requests\DataTableRequest;
use App\Models\HostingProvider;
use Illuminate\Validation\Rule;

/**
 * A page of the servers list: one tab (status), or the servers of one hosting
 * provider, in service and retired together.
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
     * The tab shown or the provider.
     *
     * @return array<string, array<mixed>>
     */
    protected function filterRules(): array
    {
        return [
            'status' => ['required_without:hosting_provider_id', Rule::enum(ServerStatus::class)],
            'hosting_provider_id' => ['integer', Rule::exists(HostingProvider::class, 'id')],
        ];
    }

    /**
     * The tab shown, or null for all the servers of a provider.
     */
    public function status(): ?ServerStatus
    {
        return $this->enum('status', ServerStatus::class);
    }

    /**
     * The provider whose servers are shown, or null for all of them.
     */
    public function hostingProviderId(): ?int
    {
        return $this->filled('hosting_provider_id') ? $this->integer('hosting_provider_id') : null;
    }
}
