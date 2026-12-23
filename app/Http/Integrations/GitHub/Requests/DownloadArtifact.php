<?php

namespace App\Http\Integrations\GitHub\Requests;

use Saloon\Enums\Method;
use Saloon\Http\SoloRequest;
use Saloon\Traits\Plugins\AlwaysThrowOnErrors;

/**
 * Downloads an artifact's zip from the signed address GitHub gave
 * (GetArtifactLocation). Sent on its own, never through GitHubConnector: no
 * token goes to that domain. The body is a stream, for its reader to stop at
 * the size it accepts.
 */
final class DownloadArtifact extends SoloRequest
{
    use AlwaysThrowOnErrors;

    protected Method $method = Method::GET;

    public function __construct(private readonly string $location) {}

    public function resolveEndpoint(): string
    {
        return $this->location;
    }

    /**
     * @return array{allow_redirects: false, stream: true}
     */
    protected function defaultConfig(): array
    {
        return ['allow_redirects' => false, 'stream' => true];
    }
}
