<?php

namespace App\Actions\Servers;

use App\Enums\ServerProvider;
use App\Enums\ServerStatus;
use App\Models\Server;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Str;

/**
 * One page of the servers list: one tab, searched and sorted in the database.
 */
final class ListServers
{
    /**
     * Each search word must be found in the name, the address or the
     * provider's name.
     *
     * @param  list<string>  $searchWords
     * @param  list<array{column: string, direction: 'asc'|'desc'}>  $orderings
     * @return array{total: int, filtered: int, servers: Collection<int, Server>}
     */
    public function handle(ServerStatus $status, array $searchWords, array $orderings, int $offset, int $limit): array
    {
        $query = Server::query()->when(
            $status === ServerStatus::Active,
            fn (Builder $query) => $query->whereNull('retired_at'),
            fn (Builder $query) => $query->whereNotNull('retired_at'),
        );

        $total = $query->count();

        foreach ($searchWords as $word) {
            $this->whereMatches($query, $word);
        }

        $filtered = $searchWords === [] ? $total : $query->count();

        foreach ($orderings as $ordering) {
            $query->orderBy($ordering['column'], $ordering['direction']);
        }

        $servers = $query->orderBy('id')->offset($offset)->limit($limit)->get();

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
        $providers = array_values(array_map(
            fn (ServerProvider $provider): string => $provider->value,
            array_filter(
                ServerProvider::cases(),
                fn (ServerProvider $provider): bool => Str::contains(Str::ascii($provider->label()), Str::ascii($word), ignoreCase: true),
            ),
        ));

        $query->where(function (Builder $query) use ($like, $providers): void {
            $query->where('name', 'like', $like)->orWhere('host', 'like', $like);

            if ($providers !== []) {
                $query->orWhereIn('provider', $providers);
            }
        });
    }
}
