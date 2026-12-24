<?php

namespace App\Http\Integrations\GitHub\Requests;

use App\Http\Integrations\GitHub\Data\CheckRun;
use App\Http\Integrations\GitHub\Data\CheckRunList;
use App\Http\Integrations\GitHub\Data\Repository;
use Carbon\CarbonImmutable;
use Illuminate\Support\Fluent;
use Saloon\Enums\Method;
use Saloon\Http\Request;
use Saloon\Http\Response;

/**
 * The checks of a commit (first 100).
 */
final class ListCheckRuns extends Request
{
    public const int PER_PAGE = 100;

    protected Method $method = Method::GET;

    public function __construct(
        private readonly Repository $repository,
        private readonly string $sha,
    ) {}

    public function resolveEndpoint(): string
    {
        return "{$this->repository->path()}/commits/{$this->sha}/check-runs";
    }

    /**
     * @return array{per_page: int}
     */
    protected function defaultQuery(): array
    {
        return ['per_page' => self::PER_PAGE];
    }

    public function createDtoFromResponse(Response $response): CheckRunList
    {
        $list = new Fluent($response->array());

        return new CheckRunList(
            total: $list->integer('total_count'),
            checkRuns: array_values(array_map(
                function (mixed $item): CheckRun {
                    $run = new Fluent(is_array($item) ? $item : []);

                    return new CheckRun(
                        name: $run->string('name')->toString(),
                        status: $run->string('status')->toString(),
                        conclusion: $run->filled('conclusion') ? $run->string('conclusion')->toString() : null,
                        id: $run->integer('id'),
                        completedAt: $run->filled('completed_at') ? CarbonImmutable::parse($run->string('completed_at')->toString()) : null,
                    );
                },
                $list->array('check_runs'),
            )),
        );
    }
}
