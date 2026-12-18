<?php

namespace App\Http\Requests\Extensions;

use App\Enums\PermissionName;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * One setting of an extension, changed in the list: its name, « par défaut »
 * or « active ». Only the fields sent change.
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
        return [
            'name' => ['sometimes', 'required', 'string', 'max:100'],
            'is_default' => ['sometimes', 'boolean'],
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
            'name' => __('extensions.fields.name'),
            'is_default' => __('extensions.fields.is_default'),
            'active' => __('extensions.fields.active'),
        ];
    }

    /**
     * The settings sent.
     *
     * @return array{name?: string, is_default?: bool, active?: bool}
     */
    public function changes(): array
    {
        $changes = [];

        if ($this->has('name')) {
            $changes['name'] = trim($this->string('name')->toString());
        }

        foreach (['is_default', 'active'] as $flag) {
            if ($this->has($flag)) {
                $changes[$flag] = $this->boolean($flag);
            }
        }

        return $changes;
    }
}
