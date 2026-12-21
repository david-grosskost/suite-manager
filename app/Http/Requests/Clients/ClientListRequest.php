<?php

namespace App\Http\Requests\Clients;

use App\Http\Requests\DataTableRequest;

/**
 * A page of the clients list (their snapshots, sorted by ListClients).
 */
final class ClientListRequest extends DataTableRequest
{
    /**
     * Client, and version (by the date of its deployment).
     *
     * @return array<string, list<string>>
     */
    protected function sortableColumns(): array
    {
        return [
            'name' => ['name'],
            'deployed' => ['deployed_at'],
        ];
    }
}
