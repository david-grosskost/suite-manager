<?php

namespace App\Http\Integrations\GitHub\Requests;

use App\Http\Integrations\GitHub\Data\InstallationToken;
use Carbon\CarbonImmutable;
use Illuminate\Support\Fluent;
use Saloon\Enums\Method;
use Saloon\Http\Request;
use Saloon\Http\Response;

/**
 * Exchanges the App's JWT for a token of one installation (valid one hour).
 * Sent by a connector authenticated as the App, never with a token.
 */
final class CreateInstallationAccessToken extends Request
{
    protected Method $method = Method::POST;

    public function __construct(private readonly int $installationId) {}

    public function resolveEndpoint(): string
    {
        return "/app/installations/{$this->installationId}/access_tokens";
    }

    public function createDtoFromResponse(Response $response): InstallationToken
    {
        $token = new Fluent($response->array());

        return new InstallationToken(
            token: $token->string('token')->toString(),
            expiresAt: CarbonImmutable::parse($token->string('expires_at')->toString()),
        );
    }
}
