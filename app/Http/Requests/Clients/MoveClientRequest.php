<?php

namespace App\Http\Requests\Clients;

use App\Actions\Clients\FindClient;
use App\Models\Server;
use App\Support\Clients\ClientRow;
use App\Support\Clients\ClientServers;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * « Modifier l'emplacement sur les serveurs »: the servers of the production
 * and of the staging (the current ones, or new ones), and the client's slug
 * typed again when the production moves. Permission: route middleware.
 */
final class MoveClientRequest extends FormRequest
{
    private ?ClientRow $row = null;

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
            // Null, or the current server: it stays.
            'production_server_id' => ['nullable', 'integer', Rule::exists('servers', 'id')],
            'staging_server_id' => ['nullable', 'integer', Rule::exists('servers', 'id')],
            'confirm' => ['nullable', 'string', 'max:100'],
        ];
    }

    /**
     * What depends on the client: something changes, a staging to move, a
     * new server that answers, the slug typed again.
     *
     * @return list<Closure(Validator): void>
     */
    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $row = $this->row();
            $production = $this->productionServer();
            $staging = $this->stagingServer();

            if ($this->filled('staging_server_id') && $row->client->stagingDeployHost === null) {
                $validator->errors()->add('staging_server_id', __('clients.move.errors.no_staging'));

                return;
            }

            if ($production === null && $staging === null) {
                $validator->errors()->add('production_server_id', __('clients.move.errors.same'));

                return;
            }

            if ($production !== null && ! $production->hosts_production) {
                $validator->errors()->add('production_server_id', __('validation.exists', ['attribute' => __('clients.move.production_server')]));
            }

            if ($staging !== null && ! $staging->hosts_staging) {
                $validator->errors()->add('staging_server_id', __('validation.exists', ['attribute' => __('clients.move.staging_server')]));
            }

            foreach (['production_server_id' => $production, 'staging_server_id' => $staging] as $field => $server) {
                if ($server?->reachable === false) {
                    $validator->errors()->add($field, __('clients.move.errors.unreachable', ['server' => $server->name]));
                }
            }

            if ($production !== null && $this->string('confirm')->trim()->toString() !== $row->client->slug()) {
                $validator->errors()->add('confirm', __('clients.move.errors.confirm', ['slug' => $row->client->slug()]));
            }
        }];
    }

    /**
     * The client, with the servers it is on now.
     */
    public function row(): ClientRow
    {
        if ($this->row === null) {
            $client = app(FindClient::class)->handle((string) $this->route('slug')) ?? abort(404);
            $this->row = app(ClientServers::class)->row($client);
        }

        return $this->row;
    }

    /**
     * The production's new server; null when it stays where it is.
     */
    public function productionServer(): ?Server
    {
        if (! $this->filled('production_server_id')) {
            return null;
        }

        $server = Server::query()->find($this->integer('production_server_id'));

        return $server === null || $server->id === $this->row()->server?->id ? null : $server;
    }

    /**
     * The staging's new server; null when it stays, or without a staging.
     */
    public function stagingServer(): ?Server
    {
        if (! $this->filled('staging_server_id')) {
            return null;
        }

        $server = Server::query()->find($this->integer('staging_server_id'));

        return $server === null || $server->id === $this->row()->stagingServer?->id ? null : $server;
    }
}
