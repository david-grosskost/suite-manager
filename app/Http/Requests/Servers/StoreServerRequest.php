<?php

namespace App\Http\Requests\Servers;

use App\Models\Server;

/**
 * The form recording a new server.
 */
final class StoreServerRequest extends ServerRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return $this->user()?->can('create', Server::class) ?? false;
    }

    /**
     * No server yet.
     */
    protected function editedServer(): ?Server
    {
        return null;
    }
}
