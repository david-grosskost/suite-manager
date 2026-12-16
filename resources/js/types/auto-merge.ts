// What the « Fusions automatiques » page receives (App\Http\Resources\AutoMergeDecisionResource).
export interface AutoMergeDecision {
    id: number;
    repository: string;
    pull_number: number;
    title: string;
    html_url: string;
    merged: boolean;
    outcome: string;
    outcome_label: string;
    detail: string | null;
    created_at: string;
}
