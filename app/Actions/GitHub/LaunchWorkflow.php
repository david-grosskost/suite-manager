<?php

namespace App\Actions\GitHub;

use App\Http\Integrations\GitHub\Data\DispatchedRun;
use App\Http\Integrations\GitHub\Data\Repository;
use App\Http\Integrations\GitHub\GitHubConnector;
use App\Http\Integrations\GitHub\Requests\DispatchWorkflow;

/**
 * Launches a workflow of the platform and returns the run GitHub created.
 * Inputs are visible in the run's logs: never a secret, a hash at most.
 */
final class LaunchWorkflow
{
    public function __construct(private readonly GitHubConnector $github) {}

    /**
     * @param  array<string, string|bool|int>  $inputs
     */
    public function handle(Repository $repository, string $workflow, string $ref = 'main', array $inputs = []): DispatchedRun
    {
        /** @var DispatchedRun */
        return $this->github
            ->send(new DispatchWorkflow($repository, $workflow, $ref, $inputs))
            ->dto();
    }
}
