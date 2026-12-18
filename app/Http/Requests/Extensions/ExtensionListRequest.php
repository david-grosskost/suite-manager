<?php

namespace App\Http\Requests\Extensions;

use App\Http\Requests\DataTableRequest;

/**
 * A page of the Extensions list.
 */
final class ExtensionListRequest extends DataTableRequest
{
    /**
     * @return array<string, list<string>>
     */
    protected function sortableColumns(): array
    {
        return [
            'name' => ['name'],
            'latest_version' => ['released_at'],
            'is_default' => ['is_default'],
            'active' => ['active'],
        ];
    }
}
