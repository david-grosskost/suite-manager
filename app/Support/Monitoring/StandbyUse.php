<?php

namespace App\Support\Monitoring;

/**
 * Where a server really copies its productions, as it publishes it.
 */
final readonly class StandbyUse
{
    /**
     * @param  string|null  $host  the full address of its standby server; null: none
     * @param  string|null  $name  its name in the suite-manager, else its address
     * @param  bool  $copies  whether a copy was already made there
     * @param  string|null  $reason  why nothing is copied, when there is no standby server
     * @param  list<array{client: string, kept_on: string}>  $elsewhere  the productions it copies to another server, with the name of that one
     */
    public function __construct(
        public ?string $host,
        public ?string $name,
        public bool $copies,
        public ?string $reason,
        public array $elsewhere,
    ) {}
}
