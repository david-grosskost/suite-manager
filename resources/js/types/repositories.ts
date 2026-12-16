// What the « Dépôts GitHub » page receives (RepositorySettingsController).

// One repository and its settings (App\Http\Resources\RepositorySettingsResource).
export interface RepositorySettings {
    name: string;
    html_url: string;
    variable: { present: boolean; up_to_date: boolean };
    secret: { present: boolean; updated_at: string | null };
    error: string | null;
}

// What the synchronisation did in one repository, labels ready to show
// (App\Http\Resources\RepositorySyncResultResource).
export interface RepositorySyncResult {
    repository: string;
    variable: string | null;
    secret: string | null;
    signon_key: string | null;
    error: string | null;
}

export interface LastSync {
    status: 'running' | 'done' | 'failed';
    running: boolean;
    started_at: string;
    finished_at: string | null;
    error: string | null;
    failures: number;
    results: RepositorySyncResult[];
}
