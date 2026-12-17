<?php

namespace App\Http\Requests\Clients;

use App\Support\Clients\ClientMailSettings;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * The e-mail server of a client's production, checked as deploy.yml checks
 * it. The password may stay empty to keep the one already set.
 */
final class UpdateClientMailRequest extends FormRequest
{
    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'host' => ['required', 'string', 'max:253', 'regex:/^[a-z0-9]([a-z0-9.-]*[a-z0-9])?$/'],
            'port' => ['required', 'integer', 'between:10,65535'],
            'security' => ['required', 'in:tls,ssl,none'],
            'user' => ['nullable', 'string', 'max:255', 'regex:/^[^\x00-\x1F\x7F]*$/'],
            'from_address' => ['required', 'string', 'max:255', 'regex:/^[A-Za-z0-9._%+-]+@[A-Za-z0-9.-]+$/'],
            'from_name' => ['nullable', 'string', 'max:100', 'regex:/^[^\x00-\x1F\x7F]*$/'],
            'password' => ['nullable', 'string', 'max:255'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'host' => __('clients.mail.fields.host'),
            'port' => __('clients.mail.fields.port'),
            'security' => __('clients.mail.fields.security'),
            'user' => __('clients.mail.fields.user'),
            'from_address' => __('clients.mail.fields.from_address'),
            'from_name' => __('clients.mail.fields.from_name'),
            'password' => __('clients.mail.fields.password'),
        ];
    }

    public function settings(): ClientMailSettings
    {
        return new ClientMailSettings(
            host: $this->string('host')->lower()->toString(),
            port: $this->integer('port'),
            security: $this->string('security')->toString(),
            user: $this->filled('user') ? $this->string('user')->trim()->toString() : null,
            fromAddress: $this->string('from_address')->trim()->toString(),
            fromName: $this->filled('from_name') ? $this->string('from_name')->trim()->toString() : null,
        );
    }

    public function password(): ?string
    {
        return $this->filled('password') ? $this->string('password')->toString() : null;
    }
}
