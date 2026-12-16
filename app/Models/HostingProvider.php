<?php

namespace App\Models;

use Database\Factories\HostingProviderFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * Who rents us servers (OVH, Hostinger…), managed by administrators.
 *
 * @property int $id
 * @property string $name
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
     * The servers rented from this provider.
     *
     * @return HasMany<Server, $this>
     */
    public function servers(): HasMany
    {
        return $this->hasMany(Server::class);
    }

    /**
     * The providers offered in the server form, by name.
     *
     * @return array<int, string> names by id
     */
    public static function options(): array
    {
        return self::query()
            ->orderBy('name')
            ->get(['id', 'name'])
            ->mapWithKeys(fn (self $provider): array => [$provider->id => $provider->name])
            ->all();
    }
}
