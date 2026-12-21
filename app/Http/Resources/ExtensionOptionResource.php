<?php

namespace App\Http\Resources;

use App\Models\Extension;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * An extension offered in a form (demo creation, client actions).
 *
 * @mixin Extension
 */
final class ExtensionOptionResource extends JsonResource
{
    /**
     * The extensions a person may choose (Extension::offered(): active, not
     * in the core), by name: what every extension picker receives.
     */
    public static function offered(): AnonymousResourceCollection
    {
        return self::collection(Extension::query()->offered()->orderBy('name')->get());
    }

    /**
     * Transform the resource into an array.
     *
     * @return array{value: string, label: string, description: string, requires: list<string>, default: bool}
     */
    public function toArray(Request $request): array
    {
        return [
            'value' => $this->slug,
            'label' => $this->name,
            'description' => $this->description ?? '',
            // Installed with this one.
            'requires' => $this->requires,
            // Ticked from the start in the demo form.
            'default' => $this->is_default,
        ];
    }
}
