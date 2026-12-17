<?php

namespace App\Enums;

/**
 * How a server answered a TCP connection to one of its ports.
 */
enum PortAnswer: string
{
    /** The connection was accepted. */
    case Open = 'open';

    /** The server, or a firewall on the way, refused the connection. */
    case Refused = 'refused';

    /** No answer in time: the server is off, asleep or cut from the network. */
    case TimedOut = 'timed_out';

    /** Any other failure: unknown name, no route to the server… */
    case Unreachable = 'unreachable';

    /**
     * Whether the server answered.
     */
    public function answered(): bool
    {
        return $this === self::Open;
    }
}
