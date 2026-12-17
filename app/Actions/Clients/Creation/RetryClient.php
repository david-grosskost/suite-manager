<?php

namespace App\Actions\Clients\Creation;

use App\Jobs\PrepareClient;
use App\Models\Client;

/**
 * « Relancer »: the failed step of a client's creation runs again, once what
 * it lacked is there (the OVH key in the .env…).
 */
final class RetryClient
{
    public function handle(Client $client): void
    {
        PrepareClient::dispatch($client);
    }
}
