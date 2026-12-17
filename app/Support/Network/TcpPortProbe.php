<?php

namespace App\Support\Network;

use App\Enums\PortAnswer;

/**
 * The real probe: a plain socket, closed as soon as it is open.
 */
final class TcpPortProbe implements PortProbe
{
    /** Linux's errno for a refused connection (ECONNREFUSED). */
    private const int CONNECTION_REFUSED = 111;

    /** Linux's errno for a connection with no answer in time (ETIMEDOUT). */
    private const int CONNECTION_TIMED_OUT = 110;

    /**
     * Whether the host accepts a connection on the port within the delay.
     */
    public function knock(string $host, int $port, float $timeoutSeconds): PortAnswer
    {
        // An IPv6 address goes between brackets in an address with a port.
        $address = filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6) !== false ? "[{$host}]" : $host;

        $errorCode = 0;
        $errorMessage = '';
        // A failure is an answer here, not an error: PHP's warning is kept quiet.
        set_error_handler(fn (): bool => true);

        try {
            $socket = stream_socket_client("tcp://{$address}:{$port}", $errorCode, $errorMessage, $timeoutSeconds);
        } finally {
            restore_error_handler();
        }

        if ($socket !== false) {
            fclose($socket);

            return PortAnswer::Open;
        }

        return match (true) {
            $errorCode === self::CONNECTION_REFUSED => PortAnswer::Refused,
            $errorCode === self::CONNECTION_TIMED_OUT, str_contains(strtolower((string) $errorMessage), 'timed out') => PortAnswer::TimedOut,
            default => PortAnswer::Unreachable,
        };
    }
}
