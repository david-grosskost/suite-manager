<?php

namespace App\Actions\Servers;

use App\Enums\PortAnswer;
use App\Models\Server;
use App\Support\Network\PortProbe;

/**
 * Checks that a server answers on its SSH port, the one the workflows use: a
 * server off, asleep or cut from the network is not offered for a new demo.
 * The connection is closed at once: no sign-in, nothing sent.
 *
 * The check starts from the suite-manager's own server, not from GitHub: a
 * server that answers here may still be out of reach of some of GitHub's
 * addresses.
 */
final class CheckServerReachability
{
    /** The port the workflows connect to. */
    public const int SSH_PORT = 22;

    /** Seconds to wait for an answer. */
    public const float TIMEOUT_SECONDS = 5.0;

    public function __construct(private readonly PortProbe $probe) {}

    /**
     * Knock on the server's SSH port and record whether it answered.
     */
    public function handle(Server $server): PortAnswer
    {
        $answer = $this->probe->knock($server->host, self::SSH_PORT, self::TIMEOUT_SECONDS);
        $reachable = $answer->answered();

        $server->forceFill([
            'reachable' => $reachable,
            'reachability_checked_at' => now(),
            // Since when it answers, or does not.
            'reachability_changed_at' => $server->reachable === $reachable ? $server->reachability_changed_at : now(),
        ])->save();

        return $answer;
    }
}
