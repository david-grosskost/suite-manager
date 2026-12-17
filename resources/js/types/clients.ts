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
