// What the demo pages receive (DemoController, App\Http\Resources\DemoResource).

export interface DemoServerOption {
    id: number;
    name: string;
    provider: string;
    // Silent at the last check: listed, not offered.
    unreachable: boolean;
    unreachable_since: string | null;
}

export interface DemoExtensionOption {
    value: string;
    label: string;
    description: string;
    // The extensions installed with this one.
    requires: string[];
    // Ticked from the start (set « par défaut » in the Extensions page).
    default: boolean;
}

export type DemoStageStatus = 'pending' | 'running' | 'done' | 'failed';

export interface DemoStage {
    name: 'deploy' | 'configure' | 'seed';
    status: DemoStageStatus;
    started_at: string | null;
    completed_at: string | null;
}

export interface Demo {
    id: number;
    client_name: string;
    host: string;
    status:
        | 'creating'
        | 'ready'
        | 'failed'
        | 'deleting'
        | 'configuring'
        | 'adding_extensions'
        | 'missing';
    failure: 'launch' | 'workflow' | 'lost' | 'configuration' | 'extensions' | 'deletion' | null;
    server: string;
    extensions: string[];
    // On their way (« Ajouter des extensions »), or to launch again after a failure.
    pending_extensions: string[];
    // Created with the demonstration data.
    demo_data: boolean;
    prospect: { name: string; email: string; login: string };
    // The password is asked for apart (demos.mailbox-password), never sent here.
    mailbox: { url: string; login: string; password_known: boolean };
    created_at: string;
    launched_at: string | null;
    /** Passed to production (Passer en prod): kept, not deleted. */
    promoted_at: string | null;
    stages: DemoStage[];
    // Only for the people who follow the workflows on GitHub.
    run_url: string | null;
    can: {
        promote: boolean;
        retry: boolean;
        renew_prospect_password: boolean;
        add_extensions: boolean;
        retry_extensions: boolean;
        delete: boolean;
        forget: boolean;
        open_database: boolean;
    };
}

// Colour of each status badge.
export const demoStatusTheme = {
    creating: 'warning',
    ready: 'success',
    failed: 'danger',
    deleting: 'secondary',
    configuring: 'info',
    adding_extensions: 'info',
    missing: 'dark',
} as const;

// The fields of the creation form.
export interface DemoFormFields {
    client_name: string;
    logo: File | null;
    prospect_first_name: string;
    prospect_last_name: string;
    prospect_email: string;
    server_id: number | undefined;
    extensions: string[];
    demo_data: boolean;
}
