<?php

namespace App\Http\Requests\Clients;

use App\Http\Requests\DataTableRequest;

/**
 * A page of the clients list (read from GitHub, sorted by ListClients).
 */
final class ClientListRequest extends DataTableRequest
{
    /**
     * Client, version deployed (by date) and latest release (by date).
     *
     * @return array<string, list<string>>
     */
    protected function sortableColumns(): array
    {
        return [
            'name' => ['name'],
            'deployed' => ['deployed_at'],
            'release' => ['released_at'],
        ];
    }
}
