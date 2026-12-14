<?php

namespace App\Http\Integrations\GitHub\Requests;

use App\Http\Integrations\GitHub\Data\Repository;
use App\Http\Integrations\GitHub\Data\WorkflowJob;
use App\Http\Integrations\GitHub\Data\WorkflowStep;
use Carbon\CarbonImmutable;
use Illuminate\Support\Fluent;
use Saloon\Enums\Method;
use Saloon\Http\Request;
use Saloon\Http\Response;

/**
 * Reads the jobs of a run and their steps, to show where it is.
 */
final class ListRunJobs extends Request
{
    protected Method $method = Method::GET;

    public function __construct(
        private readonly Repository $repository,
        private readonly int $runId,
    ) {}

    public function resolveEndpoint(): string
    {
        return "{$this->repository->path()}/actions/runs/{$this->runId}/jobs";
    }

    /**
     * Our workflows have a handful of jobs: one page is enough.
     *
     * @return array{per_page: int}
     */
    protected function defaultQuery(): array
    {
        return ['per_page' => 100];
    }

    /**
     * @return list<WorkflowJob>
     */
    public function createDtoFromResponse(Response $response): array
    {
        $jobs = new Fluent($response->array());

        return array_map(
            fn (Fluent $job): WorkflowJob => new WorkflowJob(
                id: $job->integer('id'),
                name: $job->string('name')->toString(),
                status: $job->string('status')->toString(),
                conclusion: self::nullableString($job, 'conclusion'),
                steps: array_map(
                    fn (Fluent $step): WorkflowStep => new WorkflowStep(
                        number: $step->integer('number'),
                        name: $step->string('name')->toString(),
                        status: $step->string('status')->toString(),
                        conclusion: self::nullableString($step, 'conclusion'),
                    ),
                    self::items($job, 'steps'),
                ),
                startedAt: self::nullableDate($job, 'started_at'),
                completedAt: self::nullableDate($job, 'completed_at'),
            ),
            self::items($jobs, 'jobs'),
        );
    }

    /**
     * @param  Fluent<string, mixed>  $data
     * @return list<Fluent<string, mixed>>
     */
    private static function items(Fluent $data, string $key): array
    {
        return array_values(array_map(
            fn (mixed $item): Fluent => new Fluent(is_array($item) ? $item : []),
            $data->array($key),
        ));
    }

    /**
     * @param  Fluent<string, mixed>  $data
     */
    private static function nullableString(Fluent $data, string $key): ?string
    {
        return $data->filled($key) ? $data->string($key)->toString() : null;
    }

    /**
     * @param  Fluent<string, mixed>  $data
     */
    private static function nullableDate(Fluent $data, string $key): ?CarbonImmutable
    {
        $date = self::nullableString($data, $key);

        return $date === null ? null : CarbonImmutable::parse($date);
    }
}
