<?php

namespace App\Http\Resources;

use App\Enums\ClientRetirementState;
use App\Enums\ClientRetirementStep;
use App\Enums\ClientRunStatus;
use App\Enums\PermissionName;
use App\Models\ClientRetirement;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A client's retirement: its steps, why it stopped, what is left by hand.
 *
 * @property ClientRetirement $resource
 */
final class ClientRetirementResource extends JsonResource
{
    /**
     * The devkit's guide to « Retirer un client », and what to do by hand.
     */
    public const string DOC_URL = 'https://github.com/david-grosskost/suitecrm-devkit/blob/main/docs/workflows.md#retirer-un-client';

    /**
     * Transform the resource into an array.
     *
     * @return array{
     *     id: int,
     *     slug: string,
     *     name: string,
     *     state: string,
     *     forget_backups: bool,
     *     delete_repository: bool,
     *     steps: list<array{step: string, label: string, status: string, note: string|null, approval_url: string|null}>,
     *     failure: string|null,
     *     can_retry: bool,
     *     can_abandon: bool,
     *     run_url: string|null,
     *     manual: list<array{key: string, text: string, url: string}>,
     *     launched_by: string,
     *     created_at: string,
     *     finished_at: string|null,
     *     doc_url: string,
     * }
     */
    public function toArray(Request $request): array
    {
        $retirement = $this->resource;

        return [
            'id' => $retirement->id,
            'slug' => $retirement->slug,
            'name' => $retirement->name,
            'state' => $retirement->state->value,
            'forget_backups' => $retirement->forget_backups,
            'delete_repository' => $retirement->delete_repository,
            'steps' => array_map(function (ClientRetirementStep $step) use ($retirement): array {
                $status = $this->stepStatus($retirement, $step);

                return [
                    'step' => $step->value,
                    'label' => $step->label(),
                    'status' => $status,
                    'note' => $this->note($retirement, $step),
                    // The very run to approve; null while its address is unknown.
                    'approval_url' => $status === 'waiting' && filled($retirement->run_url) ? $retirement->run_url : null,
                ];
            }, ClientRetirementStep::shown()),
            'failure' => $retirement->failure,
            'can_retry' => $retirement->canRetry(),
            'can_abandon' => $retirement->canAbandon() && $request->user()?->hasPermission(PermissionName::AbandonClientOperations) === true,
            'run_url' => $retirement->run_url,
            'manual' => array_map(fn (string $key): array => [
                'key' => $key,
                'text' => __("clients.retire.manual.{$key}", ['image' => 'ghcr.io/'.config()->string('services.github.owner')."/{$retirement->repository}"]),
                'url' => $key === 'image' ? $retirement->imageSettingsUrl() : self::DOC_URL,
            ], $retirement->manualSteps()),
            'launched_by' => $retirement->launcher->name,
            'created_at' => $retirement->created_at->toIso8601String(),
            'finished_at' => $retirement->finished_at?->toIso8601String(),
            'doc_url' => self::DOC_URL,
        ];
    }

    private function stepStatus(ClientRetirement $retirement, ClientRetirementStep $step): string
    {
        $order = array_flip(array_map(fn (ClientRetirementStep $case): string => $case->value, ClientRetirementStep::cases()));

        if ($order[$step->value] < $order[$retirement->step->value]) {
            return match (true) {
                $step === ClientRetirementStep::Servers && $retirement->servers_outcome === ClientRetirement::SERVERS_NOTHING,
                $step === ClientRetirementStep::Image && $retirement->image_outcome === ClientRetirement::IMAGE_NOTHING => 'skipped',
                $step === ClientRetirementStep::Servers && $retirement->servers_outcome === ClientRetirement::SERVERS_MANUAL,
                $step === ClientRetirementStep::Image && $retirement->image_outcome === ClientRetirement::IMAGE_MANUAL => 'manual',
                default => 'done',
            };
        }

        return match (true) {
            $order[$step->value] > $order[$retirement->step->value] => 'pending',
            $retirement->state === ClientRetirementState::Failed, $retirement->isAbandoned() => 'failed',
            $retirement->run_status === ClientRunStatus::Waiting => 'waiting',
            default => 'running',
        };
    }

    /**
     * What a step found, once it is past.
     */
    private function note(ClientRetirement $retirement, ClientRetirementStep $step): ?string
    {
        $outcome = match ($step) {
            ClientRetirementStep::Servers => $retirement->servers_outcome,
            ClientRetirementStep::Repository => $retirement->repository_outcome,
            default => null,
        };

        if ($outcome === null) {
            return null;
        }

        $note = __("clients.retire.notes.{$step->value}.{$outcome}");

        return is_string($note) ? $note : null;
    }
}
