<?php

namespace App\Http\Integrations\GitHub\Requests;

use App\Http\Integrations\GitHub\Data\Repository;
use Saloon\Contracts\Body\HasBody;
use Saloon\Enums\Method;
use Saloon\Http\Request;
use Saloon\Traits\Body\HasJsonBody;

/**
 * Creates or replaces a secret of one environment, already encrypted with the
 * environment's public key.
 */
final class PutEnvironmentSecret extends Request implements HasBody
{
    use HasJsonBody;

    protected Method $method = Method::PUT;

    public function __construct(
        private readonly Repository $repository,
        private readonly string $environment,
        private readonly string $name,
        private readonly string $encryptedValue,
        private readonly string $keyId,
    ) {}

    public function resolveEndpoint(): string
    {
        return "{$this->repository->path()}/environments/{$this->environment}/secrets/{$this->name}";
    }

    /**
     * @return array{encrypted_value: string, key_id: string}
     */
    protected function defaultBody(): array
    {
        return ['encrypted_value' => $this->encryptedValue, 'key_id' => $this->keyId];
    }
}
