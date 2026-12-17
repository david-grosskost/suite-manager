<?php

namespace App\Http\Resources;

use App\Http\Integrations\GitHub\Data\Release;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @property Release $resource
 */
final class ReleaseResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array{tag: string, published_at: string, html_url: string}
     */
    public function toArray(Request $request): array
    {
        return [
            'tag' => $this->resource->tag,
            'published_at' => $this->resource->publishedAt->toIso8601String(),
            'html_url' => $this->resource->htmlUrl,
        ];
    }
}
