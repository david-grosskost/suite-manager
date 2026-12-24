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
    // Its latest scan (state), and the last valid result when that one has none; null on its own page.
    security: { state: ClientScanStatus | 'never'; label: string; former: string | null } | null;
}

export type ClientScanStatus = 'running' | 'clean' | 'critical' | 'failed' | 'lost';

// The « Sécurité » tab (App\Http\Resources\ClientSecurityResource).
export interface ClientSecurityDetails {
    scanning: boolean;
    // Why the client cannot be scanned; null when it can.
    refusal: string | null;
    // The latest scan that ended, when it gave no result.
    failure: { at: string; reason: string } | null;
    // The last valid result.
    result: {
        version: string;
        scanned_at: string;
        // The production runs another version now.
        outdated: boolean;
        old: boolean;
        os: { critical: number; high: number };
        libraries: { critical: number; high: number };
        critical: {
            id: string;
            url: string | null;
            package: string;
            installed: string;
            fixed: string;
            title: string;
        }[];
    } | null;
    history: {
        id: number;
        version: string;
        status: ClientScanStatus;
        status_label: string;
        reason: string | null;
        // null: launched by the scheduler.
        launched_by: string | null;
        created_at: string;
        html_url: string | null;
    }[];
}

// A published version (App\Http\Resources\ReleaseResource).
export interface ClientRelease {
    tag: string;
    published_at: string;
    html_url: string;
}

// A run of deploy.yml, staging.yml, extensions.yml or move.yml (App\Http\Resources\ClientRunResource).
export interface ClientRunLine {
    id: number;
    action: 'deploy' | 'staging' | 'extensions' | 'move';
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
    name: string;
    repository: string;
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

// The standby copy chosen for a production (App\Support\Clients\ClientStandbySettings):
// value and label are GitHub's own when the value is not one of the list.
export interface ClientStandbySettings {
    value: string;
    label: string;
    known: boolean;
    updated_at: string | null;
    environment_exists: boolean;
}

// With where it stands (App\Enums\StandbyChange).
export interface ClientStandby extends ClientStandbySettings {
    change: 'none' | 'pending' | 'checking' | 'blocked' | 'different';
}

// A client the suite-manager took to production (Passer en prod).
export interface ClientPromotion {
    at: string;
    // Null without the right to deploy.
    server: string | null;
    path: string | null;
    demo: string | null;
}

// What « Modifier l'emplacement sur les serveurs » offers (ListMoveOptions).
export interface ClientMoveOptions {
    slug: string;
    production: { id: number; name: string; standby: string | null }[];
    // Null: the client has no staging.
    staging: { id: number; name: string }[] | null;
    current: {
        production_id: number | null;
        production_host: string | null;
        staging_id: number | null;
        staging_host: string | null;
    };
}

export type ClientMoveStepStatus =
    'done' | 'running' | 'waiting' | 'failed' | 'pending' | 'skipped';

// The latest move of a client (App\Http\Resources\ClientMoveResource).
export interface ClientMove {
    id: number;
    state: 'running' | 'failed' | 'done' | 'abandoned';
    production: { from: string | null; to: string } | null;
    staging: { from: string | null; to: string } | null;
    steps: { step: string; label: string; status: ClientMoveStepStatus }[];
    failure: string | null;
    can_retry: boolean;
    can_abandon: boolean;
    run_url: string | null;
    launched_by: string;
    created_at: string;
    doc_url: string;
    // Abandoned: what may be left to do by hand.
    leftovers: string[];
    // What is left to do by hand on the old server of the production.
    cleanup: { host: string; commands: string[] } | null;
}

// « Installer en local » (App\Support\LocalInstall): null when it could not be prepared.
export interface LocalInstall {
    repository: string;
    // The production's version the local code is on; null: main.
    version: string | null;
    command: string;
    uninstall: string;
}

// « Retirer le client »: what it removes (App\Support\Clients\RetirementTargets).
export interface ClientRetireTargets {
    slug: string;
    name: string;
    repository: string;
    image: string;
    production: string | null;
    standby: string | null;
    staging: string | null;
    key_servers: string[];
}

export type ClientRetirementStepStatus =
    'done' | 'running' | 'waiting' | 'failed' | 'pending' | 'skipped' | 'manual';

// A client's retirement (ClientRetirementResource).
export interface ClientRetirement {
    id: number;
    slug: string;
    name: string;
    state: 'running' | 'failed' | 'done' | 'abandoned';
    forget_backups: boolean;
    delete_repository: boolean;
    steps: {
        step: string;
        label: string;
        status: ClientRetirementStepStatus;
        note: string | null;
        // The GitHub run to approve, while the step waits for it.
        approval_url: string | null;
    }[];
    failure: string | null;
    can_retry: boolean;
    can_abandon: boolean;
    run_url: string | null;
    manual: { key: string; text: string; url: string }[];
    launched_by: string;
    created_at: string;
    finished_at: string | null;
    doc_url: string;
}
