// What the server pages receive (App\Http\Resources\ServerResource).

import type { Option } from '@/types/users';

export interface Server {
    id: number;
    name: string;
    host: string;
    provider: Option;
    ssh_host_key: string;
    hosts_demos: boolean;
    hosts_staging: boolean;
    hosts_production: boolean;
    is_active: boolean;
    can: {
        update: boolean;
        retire: boolean;
        reactivate: boolean;
    };
}

// The fields of the server form (creation and edition).
export interface ServerFormFields {
    name: string;
    host: string;
    provider: string;
    ssh_host_key: string;
    hosts_demos: boolean;
    hosts_staging: boolean;
    hosts_production: boolean;
}

export const hostingFlags = ['hosts_demos', 'hosts_staging', 'hosts_production'] as const;
