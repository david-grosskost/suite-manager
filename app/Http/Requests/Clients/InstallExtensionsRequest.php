<?php

namespace App\Http\Requests\Clients;

use Illuminate\Contracts\Validation\ValidationRule;

/**
 * Install extensions, at least one, on production or staging.
 */
final class InstallExtensionsRequest extends ClientActionRequest
{
    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'environment' => ['required', 'in:production,staging'],
            ...$this->extensionRules(required: true),
        ];
    }

    public function environment(): string
    {
        return $this->string('environment')->toString();
    }
}
