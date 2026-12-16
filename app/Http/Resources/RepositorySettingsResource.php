<?php

namespace App\Http\Resources;

use App\Support\GitHub\RepositorySettingsState;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @property RepositorySettingsState $resource
 */
final class RepositorySettingsResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array{
     *     name: string,
     *     html_url: string,
     *     variable: array{present: bool, up_to_date: bool},
     *     secret: array{present: bool, updated_at: string|null},
     *     error: string|null,
     * }
     */
    public function toArray(Request $request): array
    {
        $state = $this->resource;

        return [
            'name' => $state->repository->repository->name,
            'html_url' => $state->repository->htmlUrl,
            'variable' => [
                'present' => $state->variablePresent,
                'up_to_date' => $state->variableUpToDate,
            ],
            'secret' => [
                'present' => $state->secretUpdatedAt !== null,
                'updated_at' => $state->secretUpdatedAt?->toIso8601String(),
            ],
            'error' => $state->error,
        ];
    }
}
