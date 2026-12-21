<?php

namespace App\Http\Requests\Clients;

use Illuminate\Foundation\Http\FormRequest;

/**
 * « Retirer le client »: the two boxes, and the client's slug typed again
 * (checked against the client by the controller). Permission: route
 * middleware (clients.retire).
 */
final class RetireClientRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'confirm' => ['required', 'string', 'max:100', function (string $attribute, mixed $value, \Closure $fail): void {
                $slug = $this->route('slug');

                if ($value !== $slug) {
                    $fail(__('clients.retire.errors.confirm', ['slug' => is_string($slug) ? $slug : '']));
                }
            }],
            'forget_backups' => ['required', 'boolean'],
            'delete_repository' => ['required', 'boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return ['confirm.required' => __('clients.retire.errors.confirm', ['slug' => (string) $this->route('slug')])];
    }
}
