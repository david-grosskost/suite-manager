<?php

namespace Tests\Fakes;

use App\Enums\PortAnswer;
use App\Support\Network\PortProbe;

/**
 * A probe that knocks on nothing: it gives the answer it was set up with, and
 * remembers where it was asked to knock.
 */
final class FakePortProbe implements PortProbe
{
    /** @var list<array{host: string, port: int, timeout: float}> */
    public array $knocks = [];

    /**
     * @param  array<string, PortAnswer>  $answers  per host; any other host gets $default
     */
    public function __construct(
        private readonly PortAnswer $default = PortAnswer::Open,
        private readonly array $answers = [],
    ) {}

    /**
     * Whether the host accepts a connection on the port within the delay.
     */
    public function knock(string $host, int $port, float $timeoutSeconds): PortAnswer
    {
        $this->knocks[] = ['host' => $host, 'port' => $port, 'timeout' => $timeoutSeconds];

        return $this->answers[$host] ?? $this->default;
    }
}
