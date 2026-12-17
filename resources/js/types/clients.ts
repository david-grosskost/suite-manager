// A line of the clients list (App\Http\Resources\ClientResource).
export interface Client {
    slug: string;
    repository: string;
    html_url: string;
    production_url: string | null;
    deploy_host: string | null;
    server: { id: number; name: string } | null;
    deployed: { version: string; at: string | null } | null;
    release: { tag: string; at: string | null; newer: boolean } | null;
    error: string | null;
}

// A published version (App\Http\Resources\ReleaseResource).
export interface ClientRelease {
    tag: string;
    published_at: string;
    html_url: string;
}

// A run of deploy.yml, staging.yml or extensions.yml (App\Http\Resources\ClientRunResource).
export interface ClientRunLine {
    id: number;
    action: 'deploy' | 'staging' | 'extensions';
    action_label: string;
    version: string | null;
    environment: 'production' | 'staging' | null;
    extensions: string | null;
    status: 'queued' | 'waiting' | 'in_progress' | 'success' | 'failure' | 'cancelled' | 'lost';
    status_label: string;
    in_progress: boolean;
    launched_by: string | null;
    created_at: string;
    html_url: string;
}

// Read from GitHub after the page is shown, or why it could not be.
export interface FromGitHub<T> {
    items: T[];
    error: string | null;
}

// What every action form gets (ClientActionController::formProps).
export interface ClientFormClient {
    slug: string;
    repository: string;
}

export interface KnownExtension {
    value: string;
    label: string;
    description: string;
}

export type ClientEnvironment = 'production' | 'staging';
