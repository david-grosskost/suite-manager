// What the monitoring pages receive (App\Http\Resources: ServerLightResource,
// SiteLightResource, MonitoringAlertResource).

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
