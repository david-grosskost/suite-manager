// What Hébergement › Configuration receives (App\Http\Resources\StandbyLinkResource).

export type StandbyLinkState = 'in-place' | 'to-do' | 'none' | 'unknown';

export interface StandbyStep {
    key: 'prepare' | 'authorize' | 'copy' | 'alert';
    // The name of the server to run the commands on.
    server: string;
    // The line of its .env, when there is one to change.
    setting: string | null;
    commands: string[];
}

export interface StandbyLink {
    server: { id: number; name: string; host: string };
    productions: number;
    chosen: { id: number; name: string } | null;
    // Null: none, or unknown.
    used: string | null;
    used_detail: string | null;
    state: StandbyLinkState;
    label: string;
    // Neither chosen nor used.
    unprotected: boolean;
    steps: StandbyStep[];
    // The name the server gives itself in the commands.
    sender: string | null;
    // The clients copied elsewhere than on its standby server.
    exceptions: { slug: string; name: string; known: boolean; kept_on: string }[];
}

export interface HostingMonitoring {
    configured: boolean;
    current: boolean;
    grafana_url: string | null;
    servers: { name: string; measures: 'sends' | 'silent' | 'unknown' }[];
}
