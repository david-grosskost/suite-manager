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
            // The released version, null before the first release.
            version: string | null;
            auth: {
                user: AuthUser | null;
                can: {
                    view_clients: boolean;
                    view_demos: boolean;
                    create_demos: boolean;
                    manage_users: boolean;
                    manage_servers: boolean;
                    view_monitoring: boolean;
                    manage_extensions: boolean;
                    manage_repositories: boolean;
                    manage_sales_account: boolean;
                };
            };
        };
        flashDataType: {
            success?: string;
            error?: string;
            // Shown once, after a demo is launched (DemoController).
            prospect_password?: string;
        };
    }
}
