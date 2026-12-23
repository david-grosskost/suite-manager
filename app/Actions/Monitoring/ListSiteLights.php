<?php

namespace App\Actions\Monitoring;

use App\Actions\Clients\ReadClients;
use App\Models\MonitoredSite;
use App\Support\Clients\ClientRow;
use App\Support\Clients\ClientServers;
use App\Support\Clients\ClientState;
use App\Support\Monitoring\BackupBoard;
use App\Support\Monitoring\MonitoringBoard;
use App\Support\Monitoring\SiteLight;

/**
 * The light of every client in production: those the suite-manager knows
 * (one that is not watched is « inconnu »), then those only Grafana knows,
 * then the addresses watched besides. A client's comes with the light of its
 * backups.
 */
final class ListSiteLights
{
    public function __construct(
        private readonly ReadClients $readClients,
        private readonly ClientServers $servers,
    ) {}

    /**
     * @return list<SiteLight>
     */
    public function handle(MonitoringBoard $board, BackupBoard $backups): array
    {
        $clients = $this->servers->rows($this->readClients->handle());
        $known = $clients->map(fn (ClientRow $row): string => $row->client->slug())->all();
        $watched = $board->sites->toBase()
            ->filter(fn (MonitoredSite $site): bool => $site->client !== null && $site->environment === 'prod')
            ->map(fn (MonitoredSite $site): string => (string) $site->client)
            ->unique();

        return [
            ...$clients
                ->filter(fn (ClientRow $row): bool => $this->isInProduction($row->client) || $watched->contains($row->client->slug()))
                ->map(fn (ClientRow $row): SiteLight => $board->client($row->client->slug(), $row->name())->withBackup($backups->client($row)->worst()))
                ->sortBy(fn (SiteLight $light): string => mb_strtolower($light->name)),
            ...$watched->diff($known)->map(function (string $slug) use ($board, $backups): SiteLight {
                $light = $board->client($slug);

                return $light->withBackup($backups->unknownClient($slug, $light->measures?->server)->worst());
            }),
            ...$board->sites->whereNull('client')->map(fn (MonitoredSite $site): SiteLight => $board->site($site)),
        ];
    }

    private function isInProduction(ClientState $client): bool
    {
        return $client->deployedVersion !== null;
    }
}
