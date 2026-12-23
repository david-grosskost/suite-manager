<?php

namespace App\Http\Integrations\GitHub\Requests;

use App\Http\Integrations\GitHub\Data\Artifact;
use App\Http\Integrations\GitHub\Data\Repository;
use Illuminate\Support\Fluent;
use Saloon\Enums\Method;
use Saloon\Http\Request;
use Saloon\Http\Response;

/**
 * The artifacts of a run that have this name.
 */
final class ListRunArtifacts extends Request
{
    protected Method $method = Method::GET;

    public function __construct(
        private readonly Repository $repository,
        private readonly int $runId,
        private readonly string $name,
    ) {}

    public function resolveEndpoint(): string
    {
        return "{$this->repository->path()}/actions/runs/{$this->runId}/artifacts";
    }

    /**
     * @return array{name: string}
     */
    protected function defaultQuery(): array
    {
        return ['name' => $this->name];
    }

    /**
     * @return list<Artifact>
     */
    public function createDtoFromResponse(Response $response): array
    {
        return array_values(array_map(
            function (mixed $item): Artifact {
                $artifact = new Fluent(is_array($item) ? $item : []);

                return new Artifact(
                    id: $artifact->integer('id'),
                    name: $artifact->string('name')->toString(),
                    size: $artifact->integer('size_in_bytes'),
                    expired: $artifact->boolean('expired'),
                );
            },
            (new Fluent($response->array()))->array('artifacts'),
        ));
    }
}
