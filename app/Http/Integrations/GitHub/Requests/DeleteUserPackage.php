<?php

namespace App\Http\Integrations\GitHub\Requests;

use Saloon\Enums\Method;
use Saloon\Http\Request;

/**
 * Deletes a container image of the owner's account on GHCR, every version.
 * GitHub documents this endpoint for personal access tokens (classic,
 * delete:packages) only: the App's installation token is expected to be
 * refused, the image then deleted by hand.
 */
final class DeleteUserPackage extends Request
{
    protected Method $method = Method::DELETE;

    public function __construct(
        private readonly string $owner,
        private readonly string $package,
    ) {}

    public function resolveEndpoint(): string
    {
        return "/users/{$this->owner}/packages/container/{$this->package}";
    }
}
