<?php

namespace App\Http\Resources;

use App\Enums\ClientRunStatus;
use App\Enums\ClientStep;
use App\Enums\ClientStepStatus;
use App\Models\Client;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A client on its way to production, for its page: its choices and its steps.
 *
 * @property Client $resource
 */
final class ClientCreationResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $client = $this->resource;
        $owner = config()->string('services.github.owner');
        $repositoryDone = $client->stepStatus(ClientStep::Repository) === ClientStepStatus::Done;

        return [
            'id' => $client->id,
            'name' => $client->name,
            'slug' => $client->slug,
            'repository' => $client->repository,
            'html_url' => $repositoryDone ? "https://github.com/{$owner}/{$client->repository}" : null,
            'demo' => $client->demo === null ? null : ['id' => $client->demo->id, 'name' => $client->demo->name()],
            'production_server' => $client->productionServer->name,
            'staging_server' => $client->stagingServer->name,
            'launched_by' => $client->launcher->name,
            'created_at' => $client->created_at->toIso8601String(),
            'step' => $client->step->value,
            'step_label' => $client->step->label(),
            'failure' => $client->failure,
            'failed' => $client->hasFailed(),
            // The run of the current step (authorize-key, init), and whether GitHub waits for David.
            'run_url' => $client->run_url,
            'waiting_approval' => $client->run_status === ClientRunStatus::Waiting,
            'pull_request_url' => $client->pull_request_url,
            'deploy_public_key' => $client->deploy_public_key,
            // Passer en prod: which of its two jobs runs, or waits for the approval.
            'promote_stage' => $client->step === ClientStep::Promote && $client->promote_stage !== null
                ? __('clients.creation.promote.stage_'.$client->promote_stage)
                : null,
            // Failed after the demo's restore began: no « Relancer ».
            'admin_needed' => $client->hasFailed() && $client->retry_blocked,
            // The suite-manager is at work: the page keeps reading.
            'working' => $client->step->isImplemented() && ! $client->hasFailed(),
            'steps' => array_map(fn (ClientStep $step): array => [
                'step' => $step->value,
                'label' => $step->label(),
                'status' => $client->stepStatus($step)->value,
                'status_label' => $client->stepStatus($step)->label(),
                'implemented' => $step->isImplemented(),
                'started_at' => $client->steps[$step->value]['started_at'] ?? null,
                'completed_at' => $client->steps[$step->value]['completed_at'] ?? null,
            ], ClientStep::path()),
            'can' => [
                'retry' => $client->canRetry() && $request->user()?->hasPermission('clients.create') === true,
            ],
        ];
    }
}
