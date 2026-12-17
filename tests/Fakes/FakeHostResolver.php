<?php

namespace Tests\Fakes;

use App\Support\Clients\HostResolver;

/**
 * Fixed addresses instead of the DNS.
 */
final class FakeHostResolver extends HostResolver
{
    /**
     * @param  array<string, list<string>>  $addresses  host name => its addresses
     */
    public function __construct(private readonly array $addresses = []) {}

    public function addresses(string $host): array
    {
        return $this->addresses[$host] ?? [];
    }
}
