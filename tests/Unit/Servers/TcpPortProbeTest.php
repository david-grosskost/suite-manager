<?php

use App\Enums\PortAnswer;
use App\Support\Network\TcpPortProbe;

/*
 * The real probe, on the machine's own loopback address: no network needed.
 * A server off or cut from the network (no answer in time) is the fake's job,
 * in the feature tests.
 */

it('finds a port that accepts connections open', function (): void {
    $server = stream_socket_server('tcp://127.0.0.1:0');
    $port = (int) substr((string) stream_socket_get_name($server, false), strlen('127.0.0.1:'));

    expect((new TcpPortProbe)->knock('127.0.0.1', $port, 1.0))->toBe(PortAnswer::Open);

    fclose($server);
});

it('finds a port where nothing listens refused', function (): void {
    // A port free a moment ago: nothing listens on it any more.
    $server = stream_socket_server('tcp://127.0.0.1:0');
    $port = (int) substr((string) stream_socket_get_name($server, false), strlen('127.0.0.1:'));
    fclose($server);

    expect((new TcpPortProbe)->knock('127.0.0.1', $port, 1.0))->toBe(PortAnswer::Refused);
});
