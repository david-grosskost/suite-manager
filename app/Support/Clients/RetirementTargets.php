<?php

namespace App\Support\Clients;

use App\Actions\Clients\Retire\RevokeClientKey;
use App\Models\Client;
use App\Models\Server;

/**
 * What « Retirer le client » removes, for its window: the servers of the
 * production, of its standby copies and of the staging, those the key leaves,
 * the image and the repository. Read from the client's row (a client found
 * in GitHub) or from its creation (one that never got that far).
 */
final readonly class RetirementTargets
{
    /**
     * @param  list<string>  $keyServers
     */
    public function __construct(
        public string $slug,
        public string $name,
        public string $repository,
        public ?string $production,
        public ?string $standby,
        public ?string $staging,
        public array $keyServers,
    ) {}

    public static function ofRow(ClientRow $row): self
    {
        $client = $row->client;

        return new self(
            slug: $client->slug(),
            name: $row->name(),
            repository: $client->repository,
            production: $row->server->name ?? $client->deployHost,
            standby: $row->server?->standbyServer?->name,
            staging: $row->stagingServer->name ?? $client->stagingDeployHost,
            keyServers: self::keyServers(),
        );
    }

    public static function ofCreation(Client $client): self
    {
        return new self(
            slug: $client->slug,
            name: $client->name,
            repository: $client->repository,
            production: $client->productionServer->name,
            standby: $client->productionServer->standbyServer?->name,
            staging: $client->stagingServer->name,
            keyServers: self::keyServers(),
        );
    }

    /**
     * @return array{slug: string, name: string, repository: string, image: string, production: string|null, standby: string|null, staging: string|null, key_servers: list<string>}
     */
    public function toArray(): array
    {
        $owner = config()->string('services.github.owner');

        return [
            'slug' => $this->slug,
            'name' => $this->name,
            'repository' => "{$owner}/{$this->repository}",
            'image' => "ghcr.io/{$owner}/{$this->repository}",
            'production' => $this->production,
            'standby' => $this->standby,
            'staging' => $this->staging,
            'key_servers' => $this->keyServers,
        ];
    }

    /**
     * @return list<string>
     */
    private static function keyServers(): array
    {
        return array_map(fn (Server $server): string => $server->name, RevokeClientKey::servers());
    }
}
