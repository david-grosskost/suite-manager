// What the user pages receive (App\Http\Resources\UserResource).

export interface Option {
    value: string;
    label: string;
}

// A role offered in the forms, with what it allows in one sentence.
export interface RoleOption extends Option {
    description: string;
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
    can: {
        update: boolean;
        change_role: boolean;
        deactivate: boolean;
        reactivate: boolean;
        resend_invitation: boolean;
    };
}
