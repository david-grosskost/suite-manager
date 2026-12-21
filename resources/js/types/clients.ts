// A line of the clients list (App\Http\Resources\ClientResource).
export interface Client {
    slug: string;
    name: string;
    repository: string;
    html_url: string;
    production_url: string | null;
    deploy_host: string | null;
    server: { id: number; name: string } | null;
    // Set on the production's server: the one that takes it over.
    standby_server: { id: number; name: string } | null;
    // Its staging's DEPLOY_HOST and recorded server; null without a staging.
    staging: { host: string; server: { id: number; name: string } | null } | null;
    deployed: { version: string; at: string | null } | null;
    release: { tag: string; at: string | null; newer: boolean } | null;
    error: string | null;
    // Being created by the suite-manager: its current step.
    creation: { step: string; label: string; failed: boolean } | null;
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

// The demo a client is created from (« Passer en prod » form).
export interface CreationDemo {
    id: number;
    client_name: string;
    name: string;
    server_id: number;
}

// A server offered for a client's production or staging.
export interface CreationServer {
    id: number;
    name: string;
    host: string;
    unreachable?: boolean;
}

export type ClientStepStatus = 'pending' | 'running' | 'done' | 'failed';

// A client on its way to production (App\Http\Resources\ClientCreationResource).
export interface ClientCreation {
    id: number;
    name: string;
    slug: string;
    repository: string;
    html_url: string | null;
    demo: { id: number; name: string } | null;
    production_server: string;
    staging_server: string;
    launched_by: string;
    created_at: string;
    step: string;
    step_label: string;
    failure: string | null;
    failed: boolean;
    /** The run of the current step in GitHub (authorize-key, init). */
    run_url: string | null;
    waiting_approval: boolean;
    pull_request_url: string | null;
    deploy_public_key: string | null;
    /** Passer en prod: « 1/2 : déploiement de la prod » or « 2/2 : reprise de la démo ». */
    promote_stage: string | null;
    /** Failed after the demo's restore began: no « Relancer ». */
    admin_needed: boolean;
    working: boolean;
    steps: {
        step: string;
        label: string;
        status: ClientStepStatus;
        status_label: string;
        implemented: boolean;
        started_at: string | null;
        completed_at: string | null;
    }[];
    can: { retry: boolean };
}

export type ClientMailSecurity = 'tls' | 'ssl' | 'none';

// The e-mail server of a client's production (App\Support\Clients\ClientMailSettings):
// never its password, only when it was set.
export interface ClientMailSettings {
    host: string | null;
    port: number;
    security: ClientMailSecurity;
    user: string | null;
    from_address: string | null;
    from_name: string | null;
    password_set_at: string | null;
}

// A client the suite-manager took to production (Passer en prod).
export interface ClientPromotion {
    at: string;
    server: string;
    path: string;
    demo: string | null;
}
