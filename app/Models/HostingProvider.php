<?php

namespace App\Models;

use Database\Factories\HostingProviderFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * Who rents us servers (OVH, Hostinger…), managed by administrators.
 *
 * @property int $id
 * @property string $name
 * @property Carbon|null $deactivated_at
 * @property-read int|null $servers_count only when loaded with withCount or loadCount
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
#[Fillable(['name'])]
class HostingProvider extends Model
{
    /** @use HasFactory<HostingProviderFactory> */
    use HasFactory;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'deactivated_at' => 'datetime',
        ];
    }

    /**
     * The servers rented from this provider.
     *
     * @return HasMany<Server, $this>
     */
    public function servers(): HasMany
    {
        return $this->hasMany(Server::class);
    }

    /**
     * Whether the provider is offered in the server form.
     */
    public function isActive(): bool
    {
        return $this->deactivated_at === null;
    }

    /**
     * The providers offered in the server form, by name, plus the one a
     * server already uses (kept even when deactivated).
     *
     * @return array<int, string> names by id
     */
    public static function options(?int $currentId = null): array
    {
        return self::query()
            ->where(fn (Builder $query) => $query
                ->whereNull('deactivated_at')
                ->when($currentId !== null, fn (Builder $query) => $query->orWhere('id', $currentId)))
            ->orderBy('name')
            ->get(['id', 'name'])
            ->mapWithKeys(fn (self $provider): array => [$provider->id => $provider->name])
            ->all();
    }
}
