<?php

namespace App\Http\Requests\Push;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * The browser to turn push notifications off on: its endpoint.
 */
final class UnsubscribeFromPushRequest extends FormRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'endpoint' => ['required', 'string'],
        ];
    }
}
