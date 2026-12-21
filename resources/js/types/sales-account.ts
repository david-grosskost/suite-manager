// The salesperson's account of the demos, as read in GitHub (SalesAccount::toArray).
export interface SalesAccount {
    first_name: string | null;
    last_name: string | null;
    email: string | null;
    // GitHub never gives the hash back: only whether it is set.
    password_set: boolean;
}
