// What the user pages receive (App\Http\Resources\UserResource).

export interface Option {
    value: string;
    label: string;
}

export interface User {
    id: number;
    name: string;
    email: string;
    role: Option | null;
    is_active: boolean;
    has_pending_invitation: boolean;
    last_login_at: string | null;
    can: {
        update: boolean;
        change_role: boolean;
        deactivate: boolean;
        reactivate: boolean;
        resend_invitation: boolean;
    };
}

// A paginated resource collection (Laravel's paginator, wrapped in "data").
export interface Paginated<T> {
    data: T[];
    links: {
        prev: string | null;
        next: string | null;
    };
    meta: {
        current_page: number;
        last_page: number;
        from: number | null;
        to: number | null;
        total: number;
        links: { url: string | null; label: string; active: boolean }[];
    };
}
