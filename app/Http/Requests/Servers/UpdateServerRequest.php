<?php

namespace App\Http\Requests\Servers;

use App\Models\Server;

/**
 * The form changing a server's details.
 */
final class UpdateServerRequest extends ServerRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        $server = $this->editedServer();

        return $server !== null && ($this->user()?->can('update', $server) ?? false);
    }

    /**
     * The server of the route.
     */
    protected function editedServer(): ?Server
    {
        $server = $this->route('server');

        return $server instanceof Server ? $server : null;
    }
}
