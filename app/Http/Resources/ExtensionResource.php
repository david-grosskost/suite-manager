<?php

namespace App\Http\Resources;

use App\Models\Extension;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A row of the Extensions page.
 *
 * @mixin Extension
 */
final class ExtensionResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array{
     *     id: int,
     *     slug: string,
     *     name: string,
     *     description: string,
     *     package: string|null,
     *     repository_url: string|null,
     *     latest_version: string|null,
     *     released_at: string|null,
     *     requires: list<string>,
     *     provided_by_core: bool,
     *     is_default: bool,
     *     active: bool,
     *     missing: bool,
     * }
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'slug' => $this->slug,
            'name' => $this->name,
            'description' => $this->description ?? '',
            'package' => $this->package,
            'repository_url' => $this->repository === null
                ? null
                : 'https://github.com/'.config()->string('services.github.owner').'/'.$this->repository,
            'latest_version' => $this->latest_version,
            'released_at' => $this->released_at?->toIso8601String(),
            'requires' => $this->requires,
            'provided_by_core' => $this->provided_by_core,
            // The core's are installed everywhere: by default, always.
            'is_default' => $this->is_default || $this->provided_by_core,
            'active' => $this->active,
            'missing' => $this->missing_since !== null,
        ];
    }
}
