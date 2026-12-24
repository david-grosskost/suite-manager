<?php

namespace App\Http\Requests\Hosting;

use App\Models\Server;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * The standby server of a server: another recorded one, or none.
 */
final class ChooseStandbyServerRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return $this->user()?->can('update', $this->editedServer()) ?? false;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            // Two servers may be the standby of each other.
            'standby_server_id' => ['present', 'nullable', 'integer', Rule::exists(Server::class, 'id'), Rule::notIn([$this->editedServer()->id])],
        ];
    }

    /**
     * Get custom messages for validator errors.
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        return ['standby_server_id.not_in' => __('hosting.errors.itself')];
    }

    /**
     * Get custom attributes for validator errors.
     *
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['standby_server_id' => __('servers.fields.standby_server')];
    }

    private function editedServer(): Server
    {
        $server = $this->route('server');

        abort_unless($server instanceof Server, 404);

        return $server;
    }

    public function standby(): ?Server
    {
        return $this->filled('standby_server_id') ? Server::query()->findOrFail($this->integer('standby_server_id')) : null;
    }
}
