// What the hosting provider pages receive (App\Http\Resources\HostingProviderResource).

export interface HostingProvider {
    id: number;
    name: string;
    servers_count: number | null;
    is_active: boolean;
    can: {
        update: boolean;
        deactivate: boolean;
        reactivate: boolean;
    };
}
