<?php

namespace App\Http\Integrations\GitHub\Requests;

use App\Http\Integrations\GitHub\Data\Repository;
use App\Http\Integrations\GitHub\Data\RepositoryPublicKey;
use Illuminate\Support\Fluent;
use Saloon\Enums\Method;
use Saloon\Http\Request;
use Saloon\Http\Response;

/**
 * The public key to encrypt the secrets of one environment of a repository with.
 */
final class GetEnvironmentPublicKey extends Request
{
    protected Method $method = Method::GET;

    public function __construct(
        private readonly Repository $repository,
        private readonly string $environment,
    ) {}

    public function resolveEndpoint(): string
    {
        return "{$this->repository->path()}/environments/{$this->environment}/secrets/public-key";
    }

    public function createDtoFromResponse(Response $response): RepositoryPublicKey
    {
        $key = new Fluent($response->array());

        return new RepositoryPublicKey(
            keyId: $key->string('key_id')->toString(),
            key: $key->string('key')->toString(),
        );
    }
}
