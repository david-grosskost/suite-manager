<?php

namespace App\Actions\Extensions;

use App\Models\Extension;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

/**
 * One page of the Extensions list, searched and sorted in the database.
 */
final class ListExtensions
{
    /**
     * Each search word must be found in the name, the slug or the description.
     *
     * @param  list<string>  $searchWords
     * @param  list<array{column: string, direction: 'asc'|'desc'}>  $orderings
     * @return array{total: int, filtered: int, extensions: Collection<int, Extension>}
     */
    public function handle(array $searchWords, array $orderings, int $offset, int $limit): array
    {
        $query = Extension::query();

        $total = $query->count();

        foreach ($searchWords as $word) {
            $pattern = '%'.addcslashes($word, '%_\\').'%';
            $query->where(fn (Builder $words) => $words
                ->where('name', 'like', $pattern)
                ->orWhere('slug', 'like', $pattern)
                ->orWhere('description', 'like', $pattern));
        }

        $filtered = $searchWords === [] ? $total : $query->count();

        foreach ($orderings as $ordering) {
            $query->orderBy($ordering['column'], $ordering['direction']);
        }

        $extensions = $query->orderBy('id')->offset($offset)->limit($limit)->get();

        return ['total' => $total, 'filtered' => $filtered, 'extensions' => $extensions];
    }
}
