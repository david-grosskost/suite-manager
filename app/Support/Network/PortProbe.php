<?php

namespace App\Support\Network;

use App\Enums\PortAnswer;

/**
 * Opens a TCP connection to a port and closes it at once: nothing is sent,
 * nobody signs in. Replaced by a fake in the tests, which use no network.
 */
interface PortProbe
{
    /**
     * Whether the host accepts a connection on the port within the delay.
     */
    public function knock(string $host, int $port, float $timeoutSeconds): PortAnswer;
}
