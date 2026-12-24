<?php

namespace App\Http\Resources;

use App\Support\Clients\ClientRow;
use App\Support\Hosting\StandbyLink;
use App\Support\Monitoring\BackupBoard;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A line of Hébergement › Configuration: a server and its standby server.
 *
 * @mixin StandbyLink
 */
final class StandbyLinkResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array{
     *     server: array{id: int, name: string, host: string},
     *     productions: int,
     *     chosen: array{id: int, name: string}|null,
     *     used: string|null,
     *     used_detail: string|null,
     *     state: string,
     *     label: string,
     *     unprotected: bool,
     *     steps: list<array{key: string, server: string, setting: string|null, commands: list<string>}>,
     *     sender: string|null,
     *     exceptions: list<array{slug: string, name: string, known: bool, kept_on: string}>,
     * }
     */
    public function toArray(Request $request): array
    {
        $chosen = $this->server->standbyServer;
        $setup = $this->setup();

        return [
            'server' => ['id' => $this->server->id, 'name' => $this->server->name, 'host' => $this->server->host],
            'productions' => $this->productions->count(),
            'chosen' => $chosen === null ? null : ['id' => $chosen->id, 'name' => $chosen->name],
            'used' => $this->use?->name,
            'used_detail' => match (true) {
                $this->use === null => null,
                $this->use->host === null => $this->use->reason === null ? null : BackupBoard::reason($this->use->reason),
                default => $this->use->copies ? null : (string) __('hosting.links.no_copy_yet'),
            },
            'state' => $this->state()->value,
            'label' => $this->state()->label(),
            'unprotected' => $this->isUnprotected(),
            'steps' => $setup?->steps() ?? [],
            'sender' => $setup?->sender(),
            'exceptions' => array_map(function (array $exception): array {
                $row = $this->productions->first(fn (ClientRow $row): bool => $row->client->slug() === $exception['client']);

                return [
                    'slug' => $exception['client'],
                    'name' => $row?->name() ?? $exception['client'],
                    'known' => $row !== null,
                    'kept_on' => $exception['kept_on'],
                ];
            }, $this->use->elsewhere ?? []),
        ];
    }
}
