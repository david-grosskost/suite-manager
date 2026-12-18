<?php

namespace App\Http\Requests\Extensions;

use App\Enums\PermissionName;
use App\Models\Extension;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * One setting of an extension, changed in the list: « par défaut » or
 * « active ». Only the fields sent change. An extension of the core is
 * always installed: its « par défaut » cannot be changed.
 */
final class UpdateExtensionRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return $this->user()?->hasPermission(PermissionName::ManageExtensions) ?? false;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $extension = $this->route('extension');
        $fromCore = $extension instanceof Extension && $extension->provided_by_core;

        return [
            'is_default' => $fromCore ? ['prohibited'] : ['sometimes', 'boolean'],
            'active' => ['sometimes', 'boolean'],
        ];
    }

    /**
     * Get custom attributes for validator errors.
     *
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'is_default' => __('extensions.fields.is_default'),
            'active' => __('extensions.fields.active'),
        ];
    }

    /**
     * The settings sent.
     *
     * @return array{is_default?: bool, active?: bool}
     */
    public function changes(): array
    {
        $changes = [];

        foreach (['is_default', 'active'] as $flag) {
            if ($this->has($flag)) {
                $changes[$flag] = $this->boolean($flag);
            }
        }

        return $changes;
    }
}
