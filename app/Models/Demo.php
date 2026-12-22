<?php

namespace App\Models;

use App\Enums\DemoFailure;
use App\Enums\DemoStage;
use App\Enums\DemoStatus;
use App\Enums\PermissionName;
use App\Support\CoreVersion;
use App\Support\KebabCase;
use Database\Factories\DemoFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Support\Carbon;

/**
 * A SuiteCRM demo created for a prospect by the platform's workflows.
 *
 * @property int $id
 * @property string $client_name
 * @property string $slug atelier-martin, for demo-atelier-martin
 * @property int $server_id
 * @property-read Server $server
 * @property int $user_id
 * @property-read User $creator
 * @property string|null $prospect_first_name
 * @property string $prospect_last_name
 * @property string $prospect_email
 * @property-read Collection<int, Extension> $extensions in the order of installation
 * @property bool $demo_data
 * @property string|null $logo_url
 * @property list<string>|null $pending_extensions slugs on their way (« Ajouter des extensions »), in the order of installation
 * @property int|null $extensions_requested_by who asked for them: told when it is over
 * @property string|null $core_version the core's version it runs (0.34.1), null: not known yet
 * @property string|null $pending_version the one on its way (« Mettre à jour »), or that failed
 * @property int|null $update_requested_by who asked for it: told when it is over
 * @property string|null $mailpit_password the mailbox's password (decrypted), null: chosen on the server
 * @property DemoStatus $status
 * @property DemoFailure|null $failure
 * @property int|null $run_id the GitHub run creating, or deleting, the demo
 * @property string|null $run_url
 * @property array<string, array{status: string, started_at: string|null, completed_at: string|null}>|null $stages by DemoStage value
 * @property Carbon|null $launched_at
 * @property int $missed_checks hourly checks in a row that found nothing at its address
 * @property Carbon|null $promoted_at when it became a client's production (Passer en prod); kept
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
#[Fillable([
    'client_name', 'slug', 'server_id', 'user_id', 'prospect_first_name', 'prospect_last_name', 'prospect_email',
    'demo_data', 'logo_url', 'pending_extensions', 'extensions_requested_by', 'core_version', 'pending_version', 'update_requested_by', 'mailpit_password', 'status', 'failure', 'run_id', 'run_url', 'stages', 'launched_at', 'missed_checks', 'promoted_at',
])]
#[Hidden(['mailpit_password'])]
class Demo extends Model
{
    /** @use HasFactory<DemoFactory> */
    use HasFactory;

    /**
     * Longest slug: the workflows refuse a name above 40 characters, demo- included.
     */
    public const int MAX_SLUG_LENGTH = 35;

    /**
     * The user name of every demo's mailbox (Mailpit).
     */
    public const string MAILBOX_LOGIN = 'demo';

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'demo_data' => 'boolean',
            'mailpit_password' => 'encrypted',
            'status' => DemoStatus::class,
            'failure' => DemoFailure::class,
            'run_id' => 'integer',
            'stages' => 'array',
            'pending_extensions' => 'array',
            'extensions_requested_by' => 'integer',
            'update_requested_by' => 'integer',
            'launched_at' => 'datetime',
            'promoted_at' => 'datetime',
            'missed_checks' => 'integer',
        ];
    }

    /**
     * The slug of a client: "Demo Atelier Martin" and "Atelier Martin" give the same.
     */
    public static function slugFor(string $clientName): string
    {
        $slug = KebabCase::from($clientName);

        return str_starts_with($slug, 'demo-') ? substr($slug, strlen('demo-')) : $slug;
    }

    /**
     * Keep the demos a person may see (same rule as DemoPolicy::view()).
     *
     * @param  Builder<Demo>  $query
     */
    #[Scope]
    protected function visibleTo(Builder $query, User $viewer): void
    {
        if (! $viewer->hasPermission(PermissionName::ViewAllDemos)) {
            $query->where('user_id', $viewer->id);
        }
    }

    /**
     * The server it runs on.
     *
     * @return BelongsTo<Server, $this>
     */
    public function server(): BelongsTo
    {
        return $this->belongsTo(Server::class);
    }

    /**
     * Who created it.
     *
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    /**
     * Its name on the platform: demo-atelier-martin.
     */
    public function name(): string
    {
        return "demo-{$this->slug}";
    }

    /**
     * Whether a GitHub run is at work on it.
     */
    public function isInProgress(): bool
    {
        return in_array($this->status, DemoStatus::inProgress(), true);
    }

    /**
     * The version it can be updated to: the latest one, when it is newer.
     */
    public function availableVersion(?string $latest): ?string
    {
        return $latest !== null && $this->core_version !== null && CoreVersion::isNewer($latest, $this->core_version)
            ? $latest
            : null;
    }

    /**
     * Its extensions, in the order of installation (each one after those it needs).
     *
     * @return BelongsToMany<Extension, $this>
     */
    public function extensions(): BelongsToMany
    {
        return $this->belongsToMany(Extension::class)->orderByPivot('id');
    }

    /**
     * Its extensions as the workflows take them: "custom-theme pwa".
     */
    public function extensionList(): string
    {
        return $this->extensions->pluck('slug')->implode(' ');
    }

    /**
     * Give it these extensions, in this order (slugs not known are left out).
     *
     * @param  list<string>  $slugs
     */
    public function setExtensions(array $slugs): void
    {
        $this->extensions()->detach();
        $this->extensions()->attach(Extension::inOrder($slugs)->modelKeys());
        $this->unsetRelation('extensions');
    }

    /**
     * Add these extensions after those it has, in this order (those it has
     * already and slugs not known are left out).
     *
     * @param  list<string>  $slugs
     */
    public function addExtensions(array $slugs): void
    {
        /** @var list<string> $installed */
        $installed = $this->extensions()->pluck('slug')->all();
        $this->extensions()->attach(Extension::inOrder(array_values(array_diff($slugs, $installed)))->modelKeys());
        $this->unsetRelation('extensions');
    }

    /**
     * Its address, without https://.
     */
    public function host(): string
    {
        return "{$this->name()}.".config()->string('demos.domain');
    }

    /**
     * Its mailbox (Mailpit), which receives every e-mail SuiteCRM sends.
     */
    public function mailboxUrl(): string
    {
        return "https://mail-{$this->host()}";
    }

    /**
     * The prospect's login, as user.php of the core builds it: first.last.
     */
    public function prospectLogin(): string
    {
        return implode('.', array_filter(
            [KebabCase::from((string) $this->prospect_first_name), KebabCase::from($this->prospect_last_name)],
            fn (string $part): bool => $part !== '',
        ));
    }

    /**
     * The stages its creation goes through.
     *
     * @return list<DemoStage>
     */
    public function expectedStages(): array
    {
        return $this->demo_data
            ? DemoStage::cases()
            : [DemoStage::Deploy, DemoStage::Configure];
    }
}
