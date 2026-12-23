<?php

namespace App\Support\Monitoring;

use App\Enums\AlertSeverity;
use App\Enums\MonitoringState;
use App\Models\MonitoredServer;
use App\Models\MonitoredSite;
use App\Models\MonitoringAlert;
use App\Models\Server;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * What the pages show of the monitoring, from what was recorded: the light of
 * a server, of a client, and the alerts under way. When the reading is not
 * current (Grafana silent, not configured, or more than five minutes old),
 * every light is « inconnu », whatever was recorded.
 */
final readonly class MonitoringBoard
{
    /**
     * @param  Collection<int, MonitoredServer>  $servers
     * @param  Collection<int, MonitoredSite>  $sites
     * @param  Collection<int, MonitoringAlert>  $alerts  under way
     */
    public function __construct(
        public bool $configured,
        public bool $current,
        public ?CarbonImmutable $readAt,
        public ?string $failure,
        public ?string $grafanaUrl,
        public Collection $servers,
        public Collection $sites,
        public Collection $alerts,
    ) {}

    public function server(Server $server): ServerLight
    {
        return $this->serverLight($server->host, $server);
    }

    /**
     * A server Grafana knows, recorded in the suite-manager or not.
     */
    public function serverLight(string $host, ?Server $server = null): ServerLight
    {
        $measures = $this->servers->first(fn (MonitoredServer $monitored): bool => self::same($monitored->host, $host));
        $alerts = $this->alerts->filter(fn (MonitoringAlert $alert): bool => $alert->client === null && $alert->site === null && self::same($alert->server, $host));

        return new ServerLight($this->state($measures?->up, $alerts), $server->name ?? $host, $host, $server?->id, $measures);
    }

    /**
     * A client's production.
     */
    public function client(string $slug, ?string $name = null): SiteLight
    {
        $sites = $this->sites->filter(fn (MonitoredSite $site): bool => $site->client === $slug && $site->environment === 'prod');
        // Watched twice for a moment when it moves: the one that does not answer first.
        $measures = $sites->sortBy(fn (MonitoredSite $site): int => (int) $site->up)->first();
        $alerts = $this->alerts->filter(fn (MonitoringAlert $alert): bool => $alert->client === $slug && in_array($alert->environment, ['prod', null], true));

        return new SiteLight($this->state($measures?->up, $alerts), $name ?? $slug, $name === null ? null : $slug, $measures);
    }

    /**
     * An address watched besides the clients'.
     */
    public function site(MonitoredSite $site): SiteLight
    {
        $alerts = $this->alerts->filter(fn (MonitoringAlert $alert): bool => $alert->client === null && $alert->site === $site->address && $alert->server === $site->server);

        return new SiteLight($this->state($site->up, $alerts), $site->address, measures: $site);
    }

    /**
     * @param  Collection<int, MonitoringAlert>  $alerts
     */
    private function state(?bool $up, Collection $alerts): MonitoringState
    {
        return match (true) {
            ! $this->configured, ! $this->current => MonitoringState::Unknown,
            $up === false, $alerts->contains('severity', AlertSeverity::Critical) => MonitoringState::Problem,
            // Not measured: an alert says something is wrong, its absence nothing.
            $alerts->isNotEmpty() => MonitoringState::Warning,
            $up === null => MonitoringState::Unknown,
            default => MonitoringState::Ok,
        };
    }

    private static function same(?string $a, string $b): bool
    {
        return $a !== null && mb_strtolower($a) === mb_strtolower($b);
    }
}
