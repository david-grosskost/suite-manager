<?php

namespace App\Http\Resources;

use App\Support\GitHub\RepositorySyncResult;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @property RepositorySyncResult $resource
 */
final class RepositorySyncResultResource extends JsonResource
{
    /**
     * Transform the resource into an array: labels ready to show.
     *
     * @return array{repository: string, variable: string|null, secret: string|null, signon_key: string|null, error: string|null}
     */
    public function toArray(Request $request): array
    {
        $result = $this->resource;

        return [
            'repository' => $result->repository,
            'variable' => $result->variable?->label($result->dryRun),
            'secret' => $result->secret?->label($result->dryRun),
            'signon_key' => $result->signOnKeyLabel(),
            'error' => $result->error,
        ];
    }
}
