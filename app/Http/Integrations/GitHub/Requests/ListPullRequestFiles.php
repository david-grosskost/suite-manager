<?php

namespace App\Http\Integrations\GitHub\Requests;

use App\Http\Integrations\GitHub\Data\Repository;
use Saloon\Enums\Method;
use Saloon\Http\Request;
use Saloon\Http\Response;

/**
 * The files a pull request changes (first 100: a Dependabot pull request
 * changes a handful).
 */
final class ListPullRequestFiles extends Request
{
    public const int PER_PAGE = 100;

    protected Method $method = Method::GET;

    public function __construct(
        private readonly Repository $repository,
        private readonly int $number,
    ) {}

    public function resolveEndpoint(): string
    {
        return "{$this->repository->path()}/pulls/{$this->number}/files";
    }

    /**
     * @return array{per_page: int}
     */
    protected function defaultQuery(): array
    {
        return ['per_page' => self::PER_PAGE];
    }

    /**
     * The paths of the changed files.
     *
     * @return list<string>
     */
    public function createDtoFromResponse(Response $response): array
    {
        return array_values(array_map(
            fn (mixed $file): string => is_array($file) && is_string($file['filename'] ?? null) ? $file['filename'] : '',
            $response->array(),
        ));
    }
}
