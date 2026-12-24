<?php

namespace App\Support\Hosting;

use App\Enums\StandbyLinkState;
use App\Models\Server;
use App\Support\Clients\ClientRow;
use App\Support\Monitoring\BackupBoard;
use App\Support\Monitoring\StandbyUse;
use Illuminate\Support\Collection;

/**
 * A server that hosts productions, the standby server chosen for it in the
 * suite-manager, and the one its own setting (STANDBY_HOST) really uses.
 */
final readonly class StandbyLink
{
    /**
     * @param  StandbyUse|null  $use  what the server says; null: unknown
     * @param  Collection<int, ClientRow>  $productions
     */
    public function __construct(
        public Server $server,
        public ?StandbyUse $use,
        public Collection $productions,
    ) {}

    public function state(): StandbyLinkState
    {
        $chosen = $this->server->standbyServer;

        return match (true) {
            $this->use === null => StandbyLinkState::Unknown,
            $chosen === null && $this->use->host === null => StandbyLinkState::None,
            $chosen !== null && $this->use->copies && BackupBoard::same($this->use->host, $chosen->host) => StandbyLinkState::InPlace,
            default => StandbyLinkState::ToDo,
        };
    }

    /**
     * Without any chosen standby server, whatever the monitoring says or not.
     */
    public function isUnprotected(): bool
    {
        return $this->server->standbyServer === null && $this->use?->host === null;
    }

    /**
     * The steps to follow on the servers: to be done, or perhaps when nothing
     * says whether they were; none while no standby server is chosen.
     */
    public function setup(): ?StandbySetup
    {
        $chosen = $this->server->standbyServer;

        return $chosen !== null && $this->state() !== StandbyLinkState::InPlace ? new StandbySetup($this->server, $chosen) : null;
    }
}
