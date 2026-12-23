// What the monitoring pages receive (App\Http\Resources: ServerLightResource,
// SiteLightResource, MonitoringAlertResource, ClientBackupsResource,
// ServerBackupsResource).

export type MonitoringState = 'ok' | 'warning' | 'problem' | 'unknown';

export interface ServerLight {
    state: MonitoringState;
    label: string;
    name: string;
    host: string;
    // Null: known by Grafana only.
    server_id: number | null;
    // Shares, from 0 to 1.
    cpu: number | null;
    memory: number | null;
    disk: number | null;
}

export interface SiteLight {
    state: MonitoringState;
    label: string;
    name: string;
    // Null: not a client the Suite Manager knows.
    client_slug: string | null;
    address: string | null;
    server: string | null;
    duration_ms: number | null;
    certificate_days: number | null;
    // The more serious light of its backups; null: not a client.
    backup: { state: BackupState; label: string } | null;
}

export type BackupState = 'ok' | 'pending' | 'late' | 'missing' | 'unknown' | 'disabled';

export interface BackupLight {
    state: BackupState;
    label: string;
    taken_at: string | null;
    age: string | null;
    // Where it is kept.
    server: string | null;
    detail: string | null;
}

export interface BackupDate {
    id: number;
    taken_at: string;
    type_label: string | null;
    snapshot: string;
    server: string;
    kept_on: string | null;
}

// What the server says of the standby copy of a production.
export interface StandbyApplied {
    label: string;
    reason: string | null;
}

export interface ClientBackups {
    in_production: boolean;
    read_at: string | null;
    nightly: BackupLight;
    standby: BackupLight;
    standby_applied: StandbyApplied;
    backups: BackupDate[];
    copies: BackupDate[];
}

export interface ServerBackups {
    known: boolean;
    read_at: string | null;
    last_run: { at: string; age: string; type_label: string; succeeded: boolean } | null;
    size_bytes: number | null;
    standby_sizes: { server: string; size_bytes: number | null }[];
    productions: {
        slug: string;
        name: string;
        // Whether it has a page in the suite-manager.
        known: boolean;
        nightly: BackupLight;
        standby: BackupLight;
    }[];
}

export interface MonitoringAlert {
    id: number;
    name: string;
    severity: 'critical' | 'warning';
    severity_label: string;
    // Texts from Grafana: shown as text only, never as HTML.
    summary: string;
    description: string | null;
    started_at: string;
}
