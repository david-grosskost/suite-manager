<?php

namespace App\Http\Integrations\GitHub\Requests;

use App\Http\Integrations\GitHub\Data\Repository;
use Saloon\Enums\Method;
use Saloon\Http\Request;
use Saloon\Http\Response;

/**
 * One file of a repository, on a branch. GitHub answers 404 when it does not
 * exist.
 */
final class GetFileContent extends Request
{
    protected Method $method = Method::GET;

    public function __construct(
        private readonly Repository $repository,
        private readonly string $path,
        private readonly string $ref = 'main',
    ) {}

    public function resolveEndpoint(): string
    {
        return "{$this->repository->path()}/contents/{$this->path}";
    }

    /**
     * @return array{ref: string}
     */
    protected function defaultQuery(): array
    {
        return ['ref' => $this->ref];
    }

    /**
     * The file's text (GitHub sends it base64-encoded).
     */
    public function createDtoFromResponse(Response $response): string
    {
        $content = $response->json('content');
        $decoded = is_string($content) ? base64_decode(str_replace("\n", '', $content), true) : false;

        return $decoded === false ? '' : $decoded;
    }
}
