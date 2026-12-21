<?php

namespace App\Http\Requests\Demos;

use App\Models\Demo;
use App\Rules\OfferedExtension;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * « Ajouter des extensions »: one or more of the extensions offered that the
 * demo does not have yet (those they need are added by the action).
 */
final class AddDemoExtensionsRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return $this->user()?->can('addExtensions', $this->demo()) ?? false;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        /** @var list<string> $installed */
        $installed = $this->demo()->extensions()->pluck('slug')->all();

        return OfferedExtension::rules(required: true, installed: $installed);
    }

    /**
     * Get custom messages for validator errors.
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'extensions.required' => __('demos.extensions.errors.none'),
            'extensions.min' => __('demos.extensions.errors.none'),
        ];
    }

    /**
     * The extensions ticked, as validated.
     *
     * @return list<string>
     */
    public function slugs(): array
    {
        /** @var array<int, string> $slugs */
        $slugs = $this->validated('extensions');

        return array_values($slugs);
    }

    private function demo(): Demo
    {
        $demo = $this->route('demo');
        abort_unless($demo instanceof Demo, 404);

        return $demo;
    }
}
