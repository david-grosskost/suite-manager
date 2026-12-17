<?php

namespace App\Actions\Clients\Creation;

use App\Enums\ClientStep;
use App\Jobs\PrepareClient;
use App\Models\Client;
use App\Models\Demo;
use App\Models\Server;
use App\Models\User;

/**
 * Starts the passage of a ready demo to production: the client is recorded
 * and its steps run in the background (PrepareClient). A client still in
 * creation with the same slug is taken up where it stopped, with the servers
 * chosen now.
 */
final class StartClient
{
    public function handle(Demo $demo, string $name, Server $production, Server $staging, User $launcher): Client
    {
        $slug = Demo::slugFor($name);
        $client = Client::query()->where('slug', $slug)->first();

        $attributes = [
            'name' => $name,
            'demo_id' => $demo->id,
            'production_server_id' => $production->id,
            'staging_server_id' => $staging->id,
        ];

        if ($client === null) {
            $client = Client::query()->create([
                ...$attributes,
                'slug' => $slug,
                'repository' => Client::repositoryFor($slug),
                'step' => ClientStep::Repository,
                'user_id' => $launcher->id,
            ]);
        } else {
            $client->update([...$attributes, 'failure' => null]);
        }

        PrepareClient::dispatch($client);

        return $client;
    }
}
