// What the demo pages receive (DemoController, App\Http\Resources\DemoResource).

export interface DemoServerOption {
    id: number;
    name: string;
    provider: string;
    // Silent at the last check: listed, not offered.
    unreachable: boolean;
    unreachable_since: string | null;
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
        | 'updating'
        | 'missing';
    failure:
        | 'launch'
        | 'workflow'
        | 'lost'
        | 'configuration'
        | 'extensions'
        | 'update'
        | 'deletion'
        | null;
    server: string;
    // The core's version it runs (0.34.1), null: not known yet.
    core_version: string | null;
    // The latest one, when newer (« Mettre à jour »).
    available_version: string | null;
    // On its way, or the one that failed.
    pending_version: string | null;
    extensions: string[];
    // Their slugs, for the extension picker.
    extension_slugs: string[];
    // On their way (« Ajouter des extensions »), or to launch again after a failure.
    pending_extensions: string[];
    // Created with the demonstration data.
    demo_data: boolean;
    prospect: { name: string; email: string; login: string };
    // The password is asked for apart (demos.mailbox-password), never sent here.
    // Null for a demo not ready, or without the right to open its mailbox.
    mailbox: { url: string; login: string; password_known: boolean } | null;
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
        update: boolean;
        local_install: boolean;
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
    updating: 'info',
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
