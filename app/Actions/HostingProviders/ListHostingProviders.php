<?php

namespace App\Actions\HostingProviders;

use App\Models\HostingProvider;
use Illuminate\Database\Eloquent\Collection;

/**
 * One page of the providers list, searched and sorted in the database, with
 * the number of servers of each provider.
 */
final class ListHostingProviders
{
    /**
     * Each search word must be found in the name.
     *
     * @param  list<string>  $searchWords
     * @param  list<array{column: string, direction: 'asc'|'desc'}>  $orderings
     * @return array{total: int, filtered: int, providers: Collection<int, HostingProvider>}
     */
    public function handle(array $searchWords, array $orderings, int $offset, int $limit): array
    {
        $query = HostingProvider::query();

        $total = $query->count();

        foreach ($searchWords as $word) {
            $query->where('name', 'like', '%'.addcslashes($word, '%_\\').'%');
        }

        $filtered = $searchWords === [] ? $total : $query->count();

        foreach ($orderings as $ordering) {
            $query->orderBy($ordering['column'], $ordering['direction']);
        }

        $providers = $query->withCount('servers')->orderBy('id')->offset($offset)->limit($limit)->get();

        return ['total' => $total, 'filtered' => $filtered, 'providers' => $providers];
    }
}
