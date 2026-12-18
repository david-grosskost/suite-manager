<?php

namespace App\Support\Servers;

/**
 * One thing installed on a server: a demo, a client's staging or production.
 * Url: its address; state: its state or version; href: its page in the
 * suite-manager.
 */
final readonly class Installation
{
    public function __construct(
        public string $name,
        public string $url,
        public string $state,
        public string $href,
    ) {}

    /**
     * @return array{name: string, url: string, state: string, href: string}
     */
    public function toArray(): array
    {
        return ['name' => $this->name, 'url' => $this->url, 'state' => $this->state, 'href' => $this->href];
    }
}
