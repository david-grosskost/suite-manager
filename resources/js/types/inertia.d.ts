// Props shared with every page (HandleInertiaRequests::share) and flash data
// (Inertia::flash in the controllers).
import '@inertiajs/core';

export interface AuthUser {
    name: string;
    email: string;
    role: string | null;
}

declare module '@inertiajs/core' {
    export interface InertiaConfig {
        sharedPageProps: {
            auth: {
                user: AuthUser | null;
                can: {
                    manage_users: boolean;
                    manage_servers: boolean;
                };
            };
        };
        flashDataType: {
            success?: string;
        };
    }
}
