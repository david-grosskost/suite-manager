<?php

namespace App\Http\Requests\HostingProviders;

use App\Models\HostingProvider;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * The provider form, shared by creation and edition.
 */
abstract class HostingProviderRequest extends FormRequest
{
    /**
     * The provider being edited, or null for a new one.
     */
    abstract protected function editedProvider(): ?HostingProvider;

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'name' => [
                'required', 'string', 'max:100',
                Rule::unique(HostingProvider::class)->ignore($this->editedProvider()),
            ],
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
            'name' => __('hosting_providers.fields.name'),
        ];
    }

    /**
     * The name, without surrounding spaces.
     */
    public function providerName(): string
    {
        return $this->string('name')->trim()->toString();
    }
}
