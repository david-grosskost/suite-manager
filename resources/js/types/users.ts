// What the user pages receive (App\Http\Resources\UserResource).

export interface Option {
    value: string;
    label: string;
}

export interface User {
    id: number;
    first_name: string;
    last_name: string;
    name: string;
    email: string;
    role: Option | null;
    is_active: boolean;
    has_pending_invitation: boolean;
    last_login_at: string | null;
    last_login_timestamp: number;
    can: {
        update: boolean;
        change_role: boolean;
        deactivate: boolean;
        reactivate: boolean;
        resend_invitation: boolean;
    };
}
