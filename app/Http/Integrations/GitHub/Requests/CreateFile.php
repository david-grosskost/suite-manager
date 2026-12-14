<?php

namespace App\Http\Integrations\GitHub\Requests;

use App\Http\Integrations\GitHub\Data\Repository;
use Illuminate\Support\Fluent;
use Saloon\Contracts\Body\HasBody;
use Saloon\Enums\Method;
use Saloon\Http\Request;
use Saloon\Http\Response;
use Saloon\Traits\Body\HasJsonBody;

/**
 * Adds a file to the default branch of a repository ("contents" API). The
 * answer is the file's raw address.
 */
final class CreateFile extends Request implements HasBody
{
    use HasJsonBody;

    protected Method $method = Method::PUT;

    public function __construct(
        private readonly Repository $repository,
        private readonly string $path,
        private readonly string $contents,
        private readonly string $message,
    ) {}

    public function resolveEndpoint(): string
    {
        return "{$this->repository->path()}/contents/{$this->path}";
    }

    /**
     * @return array{message: string, content: string}
     */
    protected function defaultBody(): array
    {
        return [
            'message' => $this->message,
            'content' => base64_encode($this->contents),
        ];
    }

    public function createDtoFromResponse(Response $response): string
    {
        // A private repository adds a temporary token to the address: dropped,
        // it must never reach the inputs of a workflow (shown in its logs).
        return (new Fluent($response->array()))->string('content.download_url')->before('?')->toString();
    }
}
