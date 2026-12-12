<?php

namespace App\Http\Requests\Demos;

use App\Http\Requests\DataTableRequest;

/**
 * A page of the demos list.
 */
final class DemoListRequest extends DataTableRequest
{
    /**
     * Creation date, client, server, creator and status.
     *
     * @return array<string, list<string>>
     */
    protected function sortableColumns(): array
    {
        return [
            'created_at' => ['created_at'],
            'client' => ['client_name'],
            // Selected by ListDemos.
            'server' => ['server_name'],
            'created_by' => ['creator_name'],
            'status' => ['status'],
        ];
    }
}
