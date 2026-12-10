<?php

namespace App\Http\Requests\Users;

use App\Enums\RoleName;
use App\Models\User;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

final class UpdateUserRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return $this->user()?->can('update', $this->editedUser()) ?? false;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $editedUser = $this->editedUser();
        $roleRules = ['required', Rule::enum(RoleName::class)];

        // One's own role cannot change (see UserPolicy::changeRole).
        if ($this->user()?->cannot('changeRole', $editedUser)) {
            $roleRules[] = Rule::in([$editedUser->role()?->value]);
        }

        return [
            'first_name' => ['required', 'string', 'max:255'],
            'last_name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255', Rule::unique(User::class)->ignore($editedUser)],
            'role' => $roleRules,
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
            'first_name' => __('users.fields.first_name'),
            'last_name' => __('users.fields.last_name'),
            'email' => __('users.fields.email'),
            'role' => __('users.fields.role'),
        ];
    }

    /**
     * Get the error messages for the defined validation rules.
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'role.in' => __('users.errors.own_role'),
        ];
    }

    /**
     * E-mail addresses are stored in lower case (Fortify signs in that way).
     */
    protected function prepareForValidation(): void
    {
        if (is_string($this->input('email'))) {
            $this->merge(['email' => Str::lower(trim($this->input('email')))]);
        }
    }

    /**
     * The role chosen in the form.
     */
    public function role(): RoleName
    {
        return RoleName::from($this->string('role')->toString());
    }

    /**
     * The user being edited (route parameter).
     */
    private function editedUser(): User
    {
        $user = $this->route('user');

        abort_unless($user instanceof User, 404);

        return $user;
    }
}
