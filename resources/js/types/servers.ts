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
    comment: string | null;
    is_active: boolean;
    // The last check of its SSH port (null: never checked, always so in local).
    reachability: {
        reachable: boolean | null;
        checked_at: string | null;
        changed_at: string | null;
    };
    can: {
        update: boolean;
        retire: boolean;
        reactivate: boolean;
        check_reachability: boolean;
    };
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
    comment: string;
}

export const hostingFlags = ['hosts_demos', 'hosts_staging', 'hosts_production'] as const;
