<?php

namespace App\Actions\Demos;

use App\Models\Demo;
use App\Models\Server;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

/**
 * One page of the demos a person may see, searched and sorted in the database.
 */
final class ListDemos
{
    /**
     * Each search word must be found in the client's name, the demo's name,
     * the server's name or the creator's name. The last two are selected as
     * server_name and creator_name, so the list can be sorted on them.
     *
     * @param  list<string>  $searchWords
     * @param  list<array{column: string, direction: 'asc'|'desc'}>  $orderings
     * @return array{total: int, filtered: int, demos: Collection<int, Demo>}
     */
    public function handle(User $viewer, array $searchWords, array $orderings, int $offset, int $limit): array
    {
        $query = Demo::query()->visibleTo($viewer);

        $total = $query->count();

        foreach ($searchWords as $word) {
            $this->whereMatches($query, $word);
        }

        $filtered = $searchWords === [] ? $total : $query->count();

        $query->select('demos.*')->addSelect([
            'server_name' => Server::query()->select('name')->whereColumn('servers.id', 'demos.server_id'),
            'creator_name' => User::query()->select('last_name')->whereColumn('users.id', 'demos.user_id'),
        ]);

        foreach ($orderings as $ordering) {
            $query->orderBy($ordering['column'], $ordering['direction']);
        }

        $demos = $query->orderByDesc('id')->with(['server', 'creator'])->offset($offset)->limit($limit)->get();

        return ['total' => $total, 'filtered' => $filtered, 'demos' => $demos];
    }

    /**
     * Keep the demos where the word appears in the client, server or creator.
     *
     * @param  Builder<Demo>  $query
     */
    private function whereMatches(Builder $query, string $word): void
    {
        $like = '%'.addcslashes($word, '%_\\').'%';

        $query->where(fn (Builder $query) => $query
            ->where('client_name', 'like', $like)
            ->orWhere('slug', 'like', $like)
            ->orWhereHas('server', fn (Builder $serverQuery) => $serverQuery->where('name', 'like', $like))
            ->orWhereHas('creator', fn (Builder $userQuery) => $userQuery
                ->where('first_name', 'like', $like)
                ->orWhere('last_name', 'like', $like)));
    }
}
