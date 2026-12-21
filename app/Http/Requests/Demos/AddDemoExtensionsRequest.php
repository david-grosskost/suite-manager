<?php

namespace App\Http\Requests\Demos;

use App\Actions\Demos\ListAddableExtensions;
use App\Models\Demo;
use App\Models\Extension;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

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
        $addable = app(ListAddableExtensions::class)->handle($this->demo())
            ->map(fn (Extension $extension): string => $extension->slug)
            ->all();

        return [
            'extensions' => ['required', 'array', 'min:1'],
            'extensions.*' => ['string', 'distinct', Rule::in($addable)],
        ];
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
            'extensions.*.in' => __('demos.extensions.errors.unavailable'),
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
