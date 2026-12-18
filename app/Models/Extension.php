<?php

namespace App\Models;

use Database\Factories\ExtensionFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Support\Carbon;

/**
 * A SuiteCRM extension (repository suitecrm-ext-<slug>), read from GitHub by
 * extensions:sync. Its « par défaut » and « active » are set in the
 * Extensions page and never overwritten by the synchronisation.
 *
 * @property int $id
 * @property string $slug french-company-fields, as the workflows take it
 * @property string $name
 * @property bool $name_customized chosen by hand (the former enum's names): the synchronisation keeps it
 * @property string|null $description
 * @property string|null $package the Composer package: owner/suitecrm-ext-<slug>
 * @property string|null $repository suitecrm-ext-<slug>
 * @property string|null $latest_version of its latest release, v1.2.0
 * @property Carbon|null $released_at
 * @property list<string> $requires slugs of the extensions it needs
 * @property bool $provided_by_core always installed with the core: never offered
 * @property bool $is_default ticked from the start in the demo form
 * @property bool $active offered in the forms
 * @property Carbon|null $missing_since no longer among the repositories
 * @property Carbon|null $synced_at
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
#[Fillable([
    'slug', 'name', 'name_customized', 'description', 'package', 'repository', 'latest_version', 'released_at',
    'requires', 'provided_by_core', 'is_default', 'active', 'missing_since', 'synced_at',
])]
class Extension extends Model
{
    /** @use HasFactory<ExtensionFactory> */
    use HasFactory;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'name_customized' => 'boolean',
            'released_at' => 'datetime',
            'requires' => 'array',
            'provided_by_core' => 'boolean',
            'is_default' => 'boolean',
            'active' => 'boolean',
            'missing_since' => 'datetime',
            'synced_at' => 'datetime',
        ];
    }

    /**
     * The extensions a person may choose: active, not already in the core.
     *
     * @param  Builder<Extension>  $query
     */
    #[Scope]
    protected function offered(Builder $query): void
    {
        $query->where('active', true)->where('provided_by_core', false);
    }

    /**
     * The demos it is installed on.
     *
     * @return BelongsToMany<Demo, $this>
     */
    public function demos(): BelongsToMany
    {
        return $this->belongsToMany(Demo::class);
    }

    /**
     * The chosen extensions and those they need (the core's excepted: they
     * are already there), each one after the ones it needs: the order of
     * installation. Names that are not known are kept, where they were.
     *
     * @param  list<string>  $slugs
     * @return list<string>
     */
    public static function withRequirements(array $slugs): array
    {
        $known = self::query()->get()->keyBy('slug');
        $ordered = [];
        $visiting = [];

        $add = function (string $slug, bool $chosen) use (&$add, &$ordered, &$visiting, $known): void {
            if (in_array($slug, $ordered, true) || isset($visiting[$slug])) {
                return;
            }

            $extension = $known->get($slug);

            if (! $chosen && $extension?->provided_by_core === true) {
                return;
            }

            $visiting[$slug] = true;

            foreach ($extension->requires ?? [] as $required) {
                $add($required, false);
            }

            $ordered[] = $slug;
        };

        foreach ($slugs as $slug) {
            $add($slug, true);
        }

        return $ordered;
    }

    /**
     * The extensions of the given slugs, in the same order.
     *
     * @param  list<string>  $slugs
     * @return Collection<int, Extension>
     */
    public static function inOrder(array $slugs): Collection
    {
        $found = self::query()->whereIn('slug', $slugs)->get()->keyBy('slug');

        return new Collection(array_values(array_filter(array_map(fn (string $slug): ?self => $found->get($slug), $slugs))));
    }
}
