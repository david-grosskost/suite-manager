<?php

namespace App\Http\Resources;

use App\Models\AutoMergeDecision;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin AutoMergeDecision
 */
final class AutoMergeDecisionResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array{
     *     id: int,
     *     repository: string,
     *     pull_number: int,
     *     title: string,
     *     html_url: string,
     *     merged: bool,
     *     outcome: string,
     *     outcome_label: string,
     *     detail: string|null,
     *     created_at: string,
     * }
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'repository' => $this->repository,
            'pull_number' => $this->pull_number,
            'title' => $this->title,
            'html_url' => $this->html_url,
            'merged' => $this->outcome->isMerge(),
            'outcome' => $this->outcome->value,
            'outcome_label' => $this->outcome->label(),
            'detail' => $this->detail,
            'created_at' => $this->created_at->toIso8601String(),
        ];
    }
}
