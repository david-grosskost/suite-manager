<?php

namespace App\Actions\Users;

use App\Enums\RoleName;
use App\Enums\UserStatus;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Str;

/**
 * One page of the users list: one tab, searched and sorted in the database.
 */
final class ListUsers
{
    /**
     * Each search word must be found in the first name, last name, e-mail
     * address or role label.
     *
     * @param  list<string>  $searchWords
     * @param  list<array{column: string, direction: 'asc'|'desc'}>  $orderings
     * @return array{total: int, filtered: int, users: Collection<int, User>}
     */
    public function handle(UserStatus $status, array $searchWords, array $orderings, int $offset, int $limit): array
    {
        $query = User::query()->when(
            $status === UserStatus::Active,
            fn (Builder $query) => $query->whereNull('deactivated_at'),
            fn (Builder $query) => $query->whereNotNull('deactivated_at'),
        );

        $total = $query->count();

        foreach ($searchWords as $word) {
            $this->whereMatches($query, $word);
        }

        $filtered = $searchWords === [] ? $total : $query->count();

        foreach ($orderings as $ordering) {
            $query->orderBy($ordering['column'], $ordering['direction']);
        }

        $users = $query->orderBy('id')->with('roles')->offset($offset)->limit($limit)->get();

        return ['total' => $total, 'filtered' => $filtered, 'users' => $users];
    }

    /**
     * Keep the users where the word appears in a searched column or role label.
     *
     * @param  Builder<User>  $query
     */
    private function whereMatches(Builder $query, string $word): void
    {
        $like = '%'.addcslashes($word, '%_\\').'%';
        $roles = array_values(array_map(
            fn (RoleName $role): string => $role->value,
            array_filter(
                RoleName::cases(),
                fn (RoleName $role): bool => Str::contains(Str::ascii($role->label()), Str::ascii($word), ignoreCase: true),
            ),
        ));

        $query->where(function (Builder $query) use ($like, $roles): void {
            $query->where('first_name', 'like', $like)
                ->orWhere('last_name', 'like', $like)
                ->orWhere('email', 'like', $like);

            if ($roles !== []) {
                $query->orWhereHas('roles', fn (Builder $roleQuery) => $roleQuery->whereIn('name', $roles));
            }
        });
    }
}
