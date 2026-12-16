<?php

namespace App\Http\Requests\HostingProviders;

use App\Http\Requests\DataTableRequest;

/**
 * A page of the providers list.
 */
final class HostingProviderListRequest extends DataTableRequest
{
    /**
     * Name and number of servers.
     *
     * @return array<string, list<string>>
     */
    protected function sortableColumns(): array
    {
        return [
            'name' => ['name'],
            'servers_count' => ['servers_count'],
        ];
    }
}
