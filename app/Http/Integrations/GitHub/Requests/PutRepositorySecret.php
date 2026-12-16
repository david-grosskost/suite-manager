<?php

namespace App\Http\Integrations\GitHub\Requests;

use App\Http\Integrations\GitHub\Data\Repository;
use Saloon\Contracts\Body\HasBody;
use Saloon\Enums\Method;
use Saloon\Http\Request;
use Saloon\Traits\Body\HasJsonBody;

/**
 * Creates or replaces an Actions secret of a repository. The value is already
 * encrypted with the repository's public key (GetRepositoryPublicKey): only
 * GitHub can open it.
 */
final class PutRepositorySecret extends Request implements HasBody
{
    use HasJsonBody;

    protected Method $method = Method::PUT;

    /**
     * @param  string  $encryptedValue  sealed box, base64-encoded
     */
    public function __construct(
        private readonly Repository $repository,
        private readonly string $name,
        private readonly string $encryptedValue,
        private readonly string $keyId,
    ) {}

    public function resolveEndpoint(): string
    {
        return "{$this->repository->path()}/actions/secrets/{$this->name}";
    }

    /**
     * @return array{encrypted_value: string, key_id: string}
     */
    protected function defaultBody(): array
    {
        return ['encrypted_value' => $this->encryptedValue, 'key_id' => $this->keyId];
    }
}
