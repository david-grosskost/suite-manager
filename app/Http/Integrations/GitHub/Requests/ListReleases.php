<?php

namespace App\Http\Integrations\GitHub\Requests;

use App\Http\Integrations\GitHub\Data\Release;
use App\Http\Integrations\GitHub\Data\Repository;
use Carbon\CarbonImmutable;
use Illuminate\Support\Fluent;
use Saloon\Enums\Method;
use Saloon\Http\Request;
use Saloon\Http\Response;

/**
 * The latest published releases of a repository, newest first (drafts are
 * left out: only those whose tag exists).
 */
final class ListReleases extends Request
{
    protected Method $method = Method::GET;

    public function __construct(
        private readonly Repository $repository,
        private readonly int $perPage = 30,
    ) {}

    public function resolveEndpoint(): string
    {
        return "{$this->repository->path()}/releases";
    }

    /**
     * @return array{per_page: int}
     */
    protected function defaultQuery(): array
    {
        return ['per_page' => $this->perPage];
    }

    /**
     * @return list<Release>
     */
    public function createDtoFromResponse(Response $response): array
    {
        $releases = array_filter(
            $response->array(),
            fn (mixed $item): bool => is_array($item) && ($item['draft'] ?? false) !== true,
        );

        return array_values(array_map(
            fn (array $item): Release => self::release($item),
            $releases,
        ));
    }

    /**
     * A release out of GitHub's answer.
     *
     * @param  array<mixed>  $item
     */
    public static function release(array $item): Release
    {
        $release = new Fluent($item);

        return new Release(
            tag: $release->string('tag_name')->toString(),
            publishedAt: CarbonImmutable::parse($release->string('published_at', 'now')->toString()),
            htmlUrl: $release->string('html_url')->toString(),
        );
    }
}
