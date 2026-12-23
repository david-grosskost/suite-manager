<?php

namespace App\Http\Integrations\GitHub\Requests;

use Saloon\Enums\Method;
use Saloon\Http\Request;

/**
 * A container image of the owner's account on GHCR. The App has no Packages
 * permission, but GitHub shows it the public images (200), as everyone's:
 * 404 then means there is none. A private one could be answered 404 too.
 */
final class GetUserPackage extends Request
{
    protected Method $method = Method::GET;

    public function __construct(
        private readonly string $owner,
        private readonly string $package,
    ) {}

    public function resolveEndpoint(): string
    {
        return "/users/{$this->owner}/packages/container/{$this->package}";
    }
}
