<?php

namespace App\Http\Resources;

use App\Models\MonitoringAlert;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin MonitoringAlert
 */
final class MonitoringAlertResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array{
     *     id: int,
     *     name: string,
     *     severity: string,
     *     severity_label: string,
     *     summary: string,
     *     description: string|null,
     *     started_at: string,
     * }
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'severity' => $this->severity->value,
            'severity_label' => $this->severity->label(),
            'summary' => $this->summary,
            'description' => $this->description,
            'started_at' => $this->started_at->toIso8601String(),
        ];
    }
}
