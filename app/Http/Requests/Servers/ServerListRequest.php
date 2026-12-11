<?php

namespace App\Http\Requests\Servers;

use App\Enums\ServerStatus;
use App\Http\Requests\DataTableRequest;
use Illuminate\Validation\Rule;

/**
 * A page of the servers list, in one tab (status).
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
     * The tab shown.
     *
     * @return array<string, array<mixed>>
     */
    protected function filterRules(): array
    {
        return [
            'status' => ['required', Rule::enum(ServerStatus::class)],
        ];
    }

    /**
     * The tab shown.
     */
    public function status(): ServerStatus
    {
        return ServerStatus::from($this->string('status')->toString());
    }
}
