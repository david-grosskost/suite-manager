<?php

namespace App\Http\Requests\HostingProviders;

use App\Enums\HostingProviderStatus;
use App\Http\Requests\DataTableRequest;
use Illuminate\Validation\Rule;

/**
 * A page of the providers list, in one tab (status).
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

    /**
     * The tab shown.
     *
     * @return array<string, array<mixed>>
     */
    protected function filterRules(): array
    {
        return [
            'status' => ['required', Rule::enum(HostingProviderStatus::class)],
        ];
    }

    /**
     * The tab shown.
     */
    public function status(): HostingProviderStatus
    {
        return HostingProviderStatus::from($this->string('status')->toString());
    }
}
