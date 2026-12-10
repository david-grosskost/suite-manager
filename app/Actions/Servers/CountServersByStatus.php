<?php

namespace App\Actions\Servers;

use App\Enums\ServerStatus;
use App\Models\Server;

/**
 * Number of servers in each tab of the servers list.
 */
final class CountServersByStatus
{
    /**
     * @return array<value-of<ServerStatus>, int>
     */
    public function handle(): array
    {
        $retired = Server::query()->whereNotNull('retired_at')->count();

        return [
            ServerStatus::Active->value => Server::query()->count() - $retired,
            ServerStatus::Retired->value => $retired,
        ];
    }
}
