<?php

namespace App\Http\Integrations\GitHub\Requests;

use App\Http\Integrations\GitHub\Data\Repository;
use Saloon\Enums\Method;
use Saloon\Http\Request;
use Saloon\Http\Response;

/**
 * Where an artifact's zip can be downloaded: a signed address on another
 * domain, valid for a minute. The redirection is not followed here, so
 * GitHub's token never leaves for that domain (DownloadArtifact does it).
 */
final class GetArtifactLocation extends Request
{
    protected Method $method = Method::GET;

    public function __construct(
        private readonly Repository $repository,
        private readonly int $artifactId,
    ) {}

    public function resolveEndpoint(): string
    {
        return "{$this->repository->path()}/actions/artifacts/{$this->artifactId}/zip";
    }

    /**
     * @return array{allow_redirects: false}
     */
    protected function defaultConfig(): array
    {
        return ['allow_redirects' => false];
    }

    /**
     * The address, or null when GitHub gave none over HTTPS.
     */
    public function createDtoFromResponse(Response $response): ?string
    {
        $location = $response->header('Location');

        return is_string($location) && str_starts_with($location, 'https://') ? $location : null;
    }
}
