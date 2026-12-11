<?php

namespace App\Http\Requests\Auth;

use App\Models\User;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rules\Password;

final class AcceptInvitationRequest extends FormRequest
{
    /**
     * Only through a valid link, for an active account still waiting for
     * its password: a used or expired link is refused.
     */
    public function authorize(): bool
    {
        $user = $this->route('user');

        return $this->hasValidSignature()
            && $user instanceof User
            && $user->isActive()
            && $user->hasPendingInvitation();
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'password' => ['required', 'string', Password::default(), 'confirmed'],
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
            'password' => __('authentication.fields.password'),
        ];
    }
}
