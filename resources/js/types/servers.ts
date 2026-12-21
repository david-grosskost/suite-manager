// What the server pages receive (App\Http\Resources\ServerResource).

// A provider offered in the server form (id and name).
export interface ProviderOption {
    value: number;
    label: string;
}

export interface Server {
    id: number;
    name: string;
    host: string;
    hosting_provider: { id: number; name: string };
    ssh_host_key: string;
    hosts_demos: boolean;
    hosts_staging: boolean;
    hosts_production: boolean;
    // The server that takes its productions over (STANDBY_HOST of the server).
    standby_server_id: number | null;
    comment: string | null;
    // The last check of its SSH port (null: never checked, always so in local).
    reachability: {
        reachable: boolean | null;
        checked_at: string | null;
        changed_at: string | null;
    };
    can: {
        update: boolean;
        delete: boolean;
        check_reachability: boolean;
    };
}

// One thing installed on a server: its name, address, state or version, and
// its page in the Suite Manager.
export interface Installation {
    name: string;
    url: string;
    state: string;
    href: string;
}

// The « Installations » tab of a server (App\Support\Servers\ServerInstallations).
export interface ServerInstallations {
    demos: Installation[];
    stagings: Installation[];
    productions: Installation[];
    count: number;
    error: string | null;
}

// The fields of the server form (creation and edition).
export interface ServerFormFields {
    name: string;
    host: string;
    hosting_provider_id: number | undefined;
    ssh_host_key: string;
    hosts_demos: boolean;
    hosts_staging: boolean;
    hosts_production: boolean;
    standby_server_id: number | null;
    comment: string;
}

export const hostingFlags = ['hosts_demos', 'hosts_staging', 'hosts_production'] as const;
