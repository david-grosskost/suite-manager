<?php

namespace App\Http\Resources;

use App\Models\HostingProvider;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin HostingProvider
 */
final class HostingProviderResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array{
     *     id: int,
     *     name: string,
     *     servers_count: int|null,
     *     can: array{update: bool},
     * }
     */
    public function toArray(Request $request): array
    {
        $actor = $request->user();

        return [
            'id' => $this->id,
            'name' => $this->name,
            'servers_count' => $this->servers_count,
            'can' => [
                'update' => $actor?->can('update', $this->resource) ?? false,
            ],
        ];
    }
}
