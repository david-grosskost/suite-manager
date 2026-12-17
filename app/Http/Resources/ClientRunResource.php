<?php

namespace App\Http\Resources;

use App\Enums\ClientAction;
use App\Enums\ClientRunStatus;
use App\Support\Clients\ClientRunLine;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @property ClientRunLine $resource
 */
final class ClientRunResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array{
     *     id: int,
     *     action: string,
     *     action_label: string,
     *     version: string|null,
     *     environment: string|null,
     *     extensions: string|null,
     *     status: string,
     *     status_label: string,
     *     in_progress: bool,
     *     launched_by: string|null,
     *     created_at: string,
     *     html_url: string,
     * }
     */
    public function toArray(Request $request): array
    {
        $line = $this->resource;
        $status = ClientRunStatus::fromRun($line->run->status, $line->run->conclusion);
        $extensions = $line->launch?->inputs['extensions'] ?? null;

        return [
            'id' => $line->run->id,
            'action' => $line->action->value,
            'action_label' => $line->action->label(),
            // deploy.yml runs from the tag it deploys; the others from main.
            'version' => $line->action === ClientAction::Deploy ? $line->run->headBranch : null,
            'environment' => $line->launch?->environment,
            'extensions' => is_string($extensions) && $extensions !== '' ? $extensions : null,
            'status' => $status->value,
            'status_label' => $status->label(),
            'in_progress' => $status->isInProgress(),
            'launched_by' => $line->launch?->launcher->name,
            'created_at' => $line->run->createdAt->toIso8601String(),
            'html_url' => $line->run->htmlUrl,
        ];
    }
}
