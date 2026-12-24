<?php

namespace App\Http\Resources;

use App\Actions\Demos\LatestCoreVersion;
use App\Enums\DemoStage;
use App\Enums\DemoStageStatus;
use App\Models\Demo;
use App\Models\Extension;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Demo
 */
final class DemoResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array{
     *     id: int,
     *     client_name: string,
     *     host: string,
     *     status: string,
     *     failure: string|null,
     *     server: string,
     *     core_version: string|null,
     *     available_version: string|null,
     *     pending_version: string|null,
     *     extensions: list<string>,
     *     extension_slugs: list<string>,
     *     pending_extensions: list<string>,
     *     demo_data: bool,
     *     prospect: array{name: string, email: string, login: string},
     *     mailbox: array{url: string, login: string, password_known: bool}|null,
     *     created_at: string,
     *     launched_at: string|null,
     *     stages: list<array{name: string, status: string, started_at: string|null, completed_at: string|null}>,
     *     run_url: string|null,
     *     can: array{promote: bool, retry: bool, renew_prospect_password: bool, add_extensions: bool, retry_extensions: bool, update: bool, local_install: bool, delete: bool, forget: bool, open_database: bool},
     * }
     */
    public function toArray(Request $request): array
    {
        $actor = $request->user();
        $stages = $this->stages ?? [];

        return [
            'id' => $this->id,
            'client_name' => $this->client_name,
            'host' => $this->host(),
            'status' => $this->status->value,
            'failure' => $this->failure?->value,
            'server' => $this->server->name,
            'core_version' => $this->core_version,
            // Newer than the demo's: « Mettre à jour ».
            'available_version' => $this->availableVersion(app(LatestCoreVersion::class)->handle()),
            'pending_version' => $this->pending_version,
            // A deactivated extension is still shown where it is installed.
            'extensions' => array_values($this->extensions->map(fn (Extension $extension): string => $extension->name)->all()),
            // For the extension picker: shown as installed.
            'extension_slugs' => array_values($this->extensions->map(fn (Extension $extension): string => $extension->slug)->all()),
            // On their way (« Ajouter des extensions »), or to launch again after a failure.
            'pending_extensions' => array_values(Extension::inOrder($this->pending_extensions ?? [])
                ->map(fn (Extension $extension): string => $extension->name)->all()),
            // Created with the demonstration data (accounts, contacts… in French).
            'demo_data' => $this->demo_data,
            'prospect' => [
                'name' => trim("{$this->prospect_first_name} {$this->prospect_last_name}"),
                'email' => $this->prospect_email,
                'login' => $this->prospectLogin(),
            ],
            // The password itself is never here: the page asks for it
            // (demos.mailbox-password), and each time is written in the log.
            // Null for a demo not ready, or without the right to open it.
            'mailbox' => $actor?->can('viewMailbox', $this->resource) !== true ? null : [
                'url' => $this->mailboxUrl(),
                'login' => Demo::MAILBOX_LOGIN,
                'password_known' => $this->mailpit_password !== null,
            ],
            'created_at' => $this->created_at->toIso8601String(),
            'launched_at' => $this->launched_at?->toIso8601String(),
            // Become a client's production (Passer en prod): kept, not deleted.
            'promoted_at' => $this->promoted_at?->toIso8601String(),
            'stages' => array_map(fn (DemoStage $stage): array => [
                'name' => $stage->value,
                'status' => $stages[$stage->value]['status'] ?? DemoStageStatus::Pending->value,
                'started_at' => $stages[$stage->value]['started_at'] ?? null,
                'completed_at' => $stages[$stage->value]['completed_at'] ?? null,
            ], $this->expectedStages()),
            'run_url' => $actor?->can('viewRun', $this->resource) ? $this->run_url : null,
            'can' => [
                'promote' => $actor?->can('promote', $this->resource) ?? false,
                'retry' => $actor?->can('retry', $this->resource) ?? false,
                'renew_prospect_password' => $actor?->can('renewProspectPassword', $this->resource) ?? false,
                'add_extensions' => $actor?->can('addExtensions', $this->resource) ?? false,
                'retry_extensions' => $actor?->can('retryExtensions', $this->resource) ?? false,
                'update' => $actor?->can('update', $this->resource) ?? false,
                'local_install' => $actor?->can('installLocally', $this->resource) ?? false,
                'delete' => $actor?->can('delete', $this->resource) ?? false,
                'forget' => $actor?->can('forget', $this->resource) ?? false,
                'open_database' => $actor?->can('openDatabase', $this->resource) ?? false,
            ],
        ];
    }
}
