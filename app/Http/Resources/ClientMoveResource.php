<?php

namespace App\Http\Resources;

use App\Enums\ClientMoveState;
use App\Enums\ClientMoveStep;
use App\Enums\ClientRunStatus;
use App\Enums\PermissionName;
use App\Models\ClientMove;
use App\Models\Server;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * The latest move of a client, for its page: where it stands, why it
 * stopped, and what is left to do by hand on the old server.
 *
 * @property ClientMove $resource
 */
final class ClientMoveResource extends JsonResource
{
    /**
     * The devkit's guide to a move, its failures and their way back.
     */
    public const string DOC_URL = 'https://github.com/david-grosskost/suitecrm-devkit/blob/main/docs/workflows.md#d%C3%A9m%C3%A9nager-une-instance';

    /**
     * The devkit whose server.sh removes the old instance: that instance's own
     * one may date from before « retire ». The only place to change; the page
     * names it.
     */
    public const string DEVKIT_VERSION = '0.48.1';

    private const string SERVER_SCRIPT_URL = 'https://raw.githubusercontent.com/david-grosskost/suitecrm-devkit/v'.self::DEVKIT_VERSION.'/deploy/server.sh';

    /**
     * Transform the resource into an array.
     *
     * @return array{
     *     id: int,
     *     state: string,
     *     production: array{from: string|null, to: string}|null,
     *     staging: array{from: string|null, to: string}|null,
     *     steps: list<array{step: string, label: string, status: string}>,
     *     failure: string|null,
     *     can_retry: bool,
     *     can_abandon: bool,
     *     leftovers: list<string>,
     *     run_url: string|null,
     *     launched_by: string,
     *     created_at: string,
     *     doc_url: string,
     *     cleanup: array{host: string, devkit: string, commands: list<string>}|null,
     * }
     */
    public function toArray(Request $request): array
    {
        $move = $this->resource;
        $canMove = $request->user()?->hasPermission(PermissionName::MoveClients) === true;

        return [
            'id' => $move->id,
            'state' => $move->state->value,
            'production' => $move->productionServer === null ? null : ['from' => $move->old_production_host, 'to' => $move->productionServer->name],
            'staging' => $move->stagingServer === null ? null : ['from' => $move->old_staging_host, 'to' => $move->stagingServer->name],
            'steps' => array_map(fn (ClientMoveStep $step): array => [
                'step' => $step->value,
                'label' => $step->label(),
                'status' => $this->stepStatus($move, $step),
            ], [ClientMoveStep::Key, ClientMoveStep::KnownHosts, ClientMoveStep::Production, ClientMoveStep::Staging]),
            'failure' => $move->failure,
            'can_retry' => $move->canRetry(),
            'can_abandon' => $move->canAbandon() && $request->user()?->hasPermission(PermissionName::AbandonClientOperations) === true,
            'leftovers' => array_map(fn (string $key): string => __("clients.move.leftovers.{$key}", [
                'servers' => implode(', ', array_map(fn (Server $server): string => $server->name, $move->unusedDestinations())),
                'production_from' => $move->old_production_host ?? '–',
                'production_to' => $move->productionServer->host ?? '–',
                'staging_from' => $move->old_staging_host ?? '–',
                'staging_to' => $move->stagingServer->host ?? '–',
            ]), $move->leftovers()),
            'run_url' => $move->run_url,
            'launched_by' => $move->launcher->name,
            'created_at' => $move->created_at->toIso8601String(),
            'doc_url' => self::DOC_URL,
            // Commands for the people who move clients.
            'cleanup' => $canMove ? $this->cleanup($move) : null,
        ];
    }

    private function stepStatus(ClientMove $move, ClientMoveStep $step): string
    {
        $skipped = ($step === ClientMoveStep::Production && $move->production_server_id === null)
            || ($step === ClientMoveStep::Staging && $move->staging_server_id === null);

        if ($skipped) {
            return 'skipped';
        }

        $order = array_flip(array_map(fn (ClientMoveStep $case): string => $case->value, ClientMoveStep::cases()));

        return match (true) {
            $order[$step->value] < $order[$move->step->value] => 'done',
            $order[$step->value] > $order[$move->step->value] => 'pending',
            $move->state === ClientMoveState::Failed, $move->state === ClientMoveState::Abandoned => 'failed',
            $move->run_status === ClientRunStatus::Waiting => 'waiting',
            default => 'running',
        };
    }

    /**
     * The commands that remove the old production from its old server, once
     * it moved, until someone says it is done.
     *
     * @return array{host: string, devkit: string, commands: list<string>}|null
     */
    private function cleanup(ClientMove $move): ?array
    {
        $slug = $move->production_slug;

        if ($move->production_moved_at === null || $move->cleaned_at !== null || $slug === null || $move->old_production_host === null) {
            return null;
        }

        return [
            'host' => $move->old_production_host,
            'devkit' => self::DEVKIT_VERSION,
            'commands' => [
                "cd /srv/suitecrm/{$slug} && curl -fsSLo server.sh ".self::SERVER_SCRIPT_URL." && bash server.sh retire {$slug}",
                "cd /srv/server && make standby@forget INSTANCE={$slug}",
            ],
        ];
    }
}
