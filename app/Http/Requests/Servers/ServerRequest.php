<?php

namespace App\Http\Requests\Servers;

use App\Models\HostingProvider;
use App\Models\Server;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Unique;

/**
 * The server form, shared by creation and edition.
 */
abstract class ServerRequest extends FormRequest
{
    /**
     * Public key types the workflows' SSH client accepts.
     */
    private const KEY_TYPES = 'ssh-ed25519|ecdsa-sha2-nistp256|ecdsa-sha2-nistp384|ecdsa-sha2-nistp521|ssh-rsa';

    /**
     * The server being edited, or null for a new one.
     */
    abstract protected function editedServer(): ?Server;

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            // Free text, only shown to people: the workflows use the address.
            'name' => ['required', 'string', 'max:63', $this->uniqueRule()],
            'host' => ['required', 'string', 'max:253', $this->hostRule(), $this->uniqueRule()],
            'hosting_provider_id' => ['required', 'integer', Rule::exists(HostingProvider::class, 'id')],
            'ssh_host_key' => ['required', 'string', 'max:4096', 'regex:/^('.self::KEY_TYPES.') [A-Za-z0-9+\/]+={0,3}$/'],
            'hosts_demos' => ['boolean'],
            'hosts_staging' => ['boolean'],
            'hosts_production' => ['boolean'],
            // Another recorded server, never itself.
            'standby_server_id' => ['nullable', 'integer', Rule::exists(Server::class, 'id'), Rule::notIn(array_filter([$this->editedServer()?->id]))],
            'comment' => ['nullable', 'string', 'max:5000'],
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
            'ssh_host_key.regex' => __('servers.errors.ssh_host_key_format'),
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
            'name' => __('servers.fields.name'),
            'host' => __('servers.fields.host'),
            'hosting_provider_id' => __('servers.fields.provider'),
            'ssh_host_key' => __('servers.fields.ssh_host_key'),
            'standby_server_id' => __('servers.fields.standby_server'),
            'comment' => __('servers.fields.comment'),
        ];
    }

    /**
     * Address in lower case; the key reduced to "type key", so a line copied
     * from ssh-keyscan or known_hosts (host first, comment last) is accepted
     * as it is.
     */
    protected function prepareForValidation(): void
    {
        if (is_string($this->input('host'))) {
            $this->merge(['host' => Str::lower(trim($this->input('host')))]);
        }

        $key = $this->input('ssh_host_key');

        if (is_string($key)) {
            $this->merge(['ssh_host_key' => $this->normalizeHostKey($key)]);
        }
    }

    /**
     * The fields to save.
     *
     * @return array{name: string, host: string, hosting_provider_id: int, ssh_host_key: string, hosts_demos: bool, hosts_staging: bool, hosts_production: bool, standby_server_id: int|null, comment: string|null}
     */
    public function details(): array
    {
        return [
            'name' => $this->string('name')->toString(),
            'host' => $this->string('host')->toString(),
            'hosting_provider_id' => $this->integer('hosting_provider_id'),
            'ssh_host_key' => $this->string('ssh_host_key')->toString(),
            'hosts_demos' => $this->boolean('hosts_demos'),
            'hosts_staging' => $this->boolean('hosts_staging'),
            'hosts_production' => $this->boolean('hosts_production'),
            'standby_server_id' => $this->filled('standby_server_id') ? $this->integer('standby_server_id') : null,
            'comment' => $this->filled('comment') ? $this->string('comment')->trim()->toString() : null,
        ];
    }

    /**
     * No other server with the same value (the edited one aside).
     */
    private function uniqueRule(): Unique
    {
        return Rule::unique(Server::class)->ignore($this->editedServer());
    }

    /**
     * A domain name (vps-ovh.example.com) or an IP address.
     */
    private function hostRule(): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail): void {
            $isIp = filter_var($value, FILTER_VALIDATE_IP) !== false;
            $isDomain = is_string($value)
                && preg_match('/^(?=.{1,253}$)([a-z0-9]([a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z]{2,63}$/', $value) === 1;

            if (! $isIp && ! $isDomain) {
                $fail(__('servers.errors.host_format'));
            }
        };
    }

    /**
     * Keep the key type and the key itself, drop what surrounds them.
     */
    private function normalizeHostKey(string $line): string
    {
        $parts = preg_split('/\s+/', trim($line)) ?: [];

        foreach ($parts as $index => $part) {
            if (preg_match('/^('.self::KEY_TYPES.')$/', $part) === 1 && isset($parts[$index + 1])) {
                return $part.' '.$parts[$index + 1];
            }
        }

        return trim($line);
    }
}
