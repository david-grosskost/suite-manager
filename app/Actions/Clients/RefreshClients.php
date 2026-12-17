<?php

namespace App\Actions\Clients;

use Illuminate\Contracts\Cache\Repository as Cache;

/**
 * Forgets what was read from GitHub about the clients: the list reads it again
 * at its next page (the « Actualiser » button).
 */
final class RefreshClients
{
    public function __construct(private readonly Cache $cache) {}

    public function handle(): void
    {
        $this->cache->forget(ReadClients::CACHE_KEY);
    }
}
