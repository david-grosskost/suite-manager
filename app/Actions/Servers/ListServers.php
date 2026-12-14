<?php

namespace App\Actions\Servers;

use App\Enums\ServerStatus;
use App\Models\HostingProvider;
use App\Models\Server;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

/**
 * One page of the servers list: one tab or every status, all providers or one,
 * searched and sorted in the database.
 */
final class ListServers
{
    /**
     * Each search word must be found in the name, the address or the
     * provider's name. The provider's name is selected as
     * hosting_provider_name, so the list can be sorted on it.
     *
     * @param  list<string>  $searchWords
     * @param  list<array{column: string, direction: 'asc'|'desc'}>  $orderings
     * @return array{total: int, filtered: int, servers: Collection<int, Server>}
     */
    public function handle(?ServerStatus $status, array $searchWords, array $orderings, int $offset, int $limit, ?int $hostingProviderId = null): array
    {
        $query = Server::query()
            ->when($status === ServerStatus::Active, fn (Builder $query) => $query->whereNull('retired_at'))
            ->when($status === ServerStatus::Retired, fn (Builder $query) => $query->whereNotNull('retired_at'))
            ->when($hostingProviderId !== null, fn (Builder $query) => $query->where('hosting_provider_id', $hostingProviderId));

        $total = $query->count();

        foreach ($searchWords as $word) {
            $this->whereMatches($query, $word);
        }

        $filtered = $searchWords === [] ? $total : $query->count();

        $query->select('servers.*')->addSelect([
            'hosting_provider_name' => HostingProvider::query()
                ->select('name')
                ->whereColumn('hosting_providers.id', 'servers.hosting_provider_id'),
        ]);

        foreach ($orderings as $ordering) {
            $query->orderBy($ordering['column'], $ordering['direction']);
        }

        $servers = $query->orderBy('id')->with('hostingProvider')->offset($offset)->limit($limit)->get();

        return ['total' => $total, 'filtered' => $filtered, 'servers' => $servers];
    }

    /**
     * Keep the servers where the word appears in the name, address or provider.
     *
     * @param  Builder<Server>  $query
     */
    private function whereMatches(Builder $query, string $word): void
    {
        $like = '%'.addcslashes($word, '%_\\').'%';

        $query->where(fn (Builder $query) => $query
            ->where('name', 'like', $like)
            ->orWhere('host', 'like', $like)
            ->orWhereHas('hostingProvider', fn (Builder $providerQuery) => $providerQuery->where('name', 'like', $like)));
    }
}
