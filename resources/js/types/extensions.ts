// What the Extensions page receives (ExtensionController, App\Http\Resources\ExtensionResource).

export interface Extension {
    id: number;
    slug: string;
    name: string;
    description: string;
    package: string | null;
    repository_url: string | null;
    latest_version: string | null;
    released_at: string | null;
    requires: string[];
    // Always installed with the core: never offered in the forms.
    provided_by_core: boolean;
    is_default: boolean;
    active: boolean;
    // No longer found among the GitHub repositories (then deactivated).
    missing: boolean;
}

// An extension a person may choose (App\Http\Resources\ExtensionOptionResource),
// for ExtensionPicker.
export interface ExtensionOption {
    value: string;
    label: string;
    description: string;
    // The extensions installed with this one.
    requires: string[];
    // Ticked from the start in a new demo (« par défaut » in the Extensions page).
    default: boolean;
}

export interface ExtensionSync {
    status: 'running' | 'done' | 'failed';
    at: string;
    error: string | null;
    running: boolean;
}
