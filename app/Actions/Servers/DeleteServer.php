<?php

namespace App\Actions\Servers;

use App\Actions\Hosting\ListStandbyLinks;
use App\Models\Server;
use App\Support\Hosting\StandbyLink;
use App\Support\Monitoring\BackupBoard;

/**
 * Deletes a server from the suite-manager, only when nothing is installed on
 * it (ReadServerInstallations): no demo, no client's staging or production,
 * and the clients read in GitHub; and when no other server counts on it to
 * take its productions over. The machine itself is not touched.
 */
final class DeleteServer
{
    public function __construct(
        private readonly ReadServerInstallations $readInstallations,
        private readonly ListStandbyLinks $listLinks,
    ) {}

    /**
     * Why it was kept, or null once deleted.
     */
    public function handle(Server $server): ?string
    {
        $installations = $this->readInstallations->handle(collect([$server]))[$server->id];

        if (! $installations->isEmpty()) {
            return __($installations->count() > 0 ? 'servers.flash.not_deleted' : 'servers.flash.not_deleted_unknown', [
                'name' => $server->name,
                'reason' => mb_lcfirst(rtrim((string) $installations->blockReason(), '.')),
            ]);
        }

        $protected = $this->protectedServers($server);

        if ($protected !== []) {
            return __('servers.flash.not_deleted_standby', ['name' => $server->name, 'servers' => implode(', ', $protected)]);
        }

        $server->delete();

        return null;
    }

    /**
     * The other servers it is the standby of: chosen here, or used for real.
     *
     * @return list<string>
     */
    private function protectedServers(Server $server): array
    {
        $links = array_filter($this->listLinks->handle(), fn (StandbyLink $link): bool => $link->server->id !== $server->id
            && ($link->server->standby_server_id === $server->id || BackupBoard::same($link->use?->host, $server->host)));

        return array_values(array_map(fn (StandbyLink $link): string => $link->server->name, $links));
    }
}
