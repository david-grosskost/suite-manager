<?php

namespace App\Http\Requests\Clients;

use Illuminate\Contracts\Validation\ValidationRule;

/**
 * Prepare the staging: copy the production or not, and extensions to try.
 */
final class PrepareStagingRequest extends ClientActionRequest
{
    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'refresh' => ['required', 'boolean'],
            ...$this->extensionRules(required: false),
        ];
    }

    public function environment(): string
    {
        return 'staging';
    }

    public function refresh(): bool
    {
        return $this->boolean('refresh');
    }
}
