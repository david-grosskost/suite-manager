<?php

namespace App\Http\Requests\Configuration;

use App\Support\Configuration\SalesAccount;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;

/**
 * The salesperson's account of the demos, checked as demo-configure.yml
 * checks it (60 characters on one line for the names, the same address
 * rule as the prospect's). The password may stay empty to keep the one set.
 */
final class UpdateSalesAccountRequest extends FormRequest
{
    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'first_name' => ['required', 'string', 'max:60', 'not_regex:/[=[:cntrl:]]/'],
            'last_name' => ['required', 'string', 'max:60', 'not_regex:/[=[:cntrl:]]/'],
            'email' => ['bail', 'required', 'string', 'max:255', 'email', 'regex:/^[^\s@=]+@[^\s@=]+\.[a-z]{2,}$/'],
            'password' => ['nullable', 'string', Password::default(), 'confirmed'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'first_name' => __('sales_account.fields.first_name'),
            'last_name' => __('sales_account.fields.last_name'),
            'email' => __('sales_account.fields.email'),
            'password' => __('sales_account.fields.password'),
        ];
    }

    public function account(): SalesAccount
    {
        return new SalesAccount(
            firstName: $this->string('first_name')->trim()->toString(),
            lastName: $this->string('last_name')->trim()->toString(),
            email: $this->string('email')->toString(),
        );
    }

    public function password(): ?string
    {
        return $this->filled('password') ? $this->string('password')->toString() : null;
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('email'))) {
            $this->merge(['email' => Str::lower(trim($this->input('email')))]);
        }
    }
}
