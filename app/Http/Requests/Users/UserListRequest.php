<?php

namespace App\Http\Requests\Users;

use App\Enums\UserStatus;
use App\Http\Requests\DataTableRequest;
use Illuminate\Validation\Rule;

/**
 * A page of the users list, in one tab (status).
 */
final class UserListRequest extends DataTableRequest
{
    /**
     * Name (last name then first name), e-mail address and last sign-in.
     *
     * @return array<string, list<string>>
     */
    protected function sortableColumns(): array
    {
        return [
            'name' => ['last_name', 'first_name'],
            'email' => ['email'],
            'last_login_at' => ['last_login_at'],
        ];
    }

    /**
     * The tab shown.
     *
     * @return array<string, array<mixed>>
     */
    protected function filterRules(): array
    {
        return [
            'status' => ['required', Rule::enum(UserStatus::class)],
        ];
    }

    /**
     * The tab shown.
     */
    public function status(): UserStatus
    {
        return UserStatus::from($this->string('status')->toString());
    }
}
