<?php

namespace App\Actions\Demos;

use App\Models\Demo;
use App\Models\Extension;
use Illuminate\Database\Eloquent\Collection;

/**
 * The extensions « Ajouter des extensions » offers for a demo: those offered
 * in the creation form (active, not in the core) that it does not have yet.
 * add-demo-extensions.yml installs nothing unless all are in the demo's image.
 */
final class ListAddableExtensions
{
    /**
     * @return Collection<int, Extension>
     */
    public function handle(Demo $demo): Collection
    {
        return Extension::query()
            ->offered()
            ->whereNotIn('id', $demo->extensions()->select('extensions.id'))
            ->orderBy('name')
            ->get();
    }
}
