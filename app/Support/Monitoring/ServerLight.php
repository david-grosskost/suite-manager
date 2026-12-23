<?php

namespace App\Support\Monitoring;

use App\Enums\MonitoringState;
use App\Models\MonitoredServer;

/**
 * The light of a server, and its latest measures (null: none).
 */
final readonly class ServerLight
{
    public function __construct(
        public MonitoringState $state,
        /** Its name in the suite-manager, else its address. */
        public string $name,
        public string $host,
        /** The recorded server, null when only Grafana knows it. */
        public ?int $serverId = null,
        public ?MonitoredServer $measures = null,
    ) {}
}
