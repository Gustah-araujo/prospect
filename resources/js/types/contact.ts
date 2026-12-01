export interface Contact {
    id: string; // UUID
    name: string;
    email: string | null;
    phone: string | null;
    company: string | null;
    notes: string | null;
    /** Whether the contact already has an active lead queued for the agents (LEAD-01). */
    has_active_lead: boolean;
    created_at: string;
    updated_at: string;
}

/**
 * Shape delivered by `ContactResource::collection($paginator)` as an Inertia
 * prop: Laravel's paginated resource collection serializes as
 * `{ data, links, meta }`.
 */
export interface PaginatedContacts {
    data: Contact[];
    links: unknown[];
    meta: {
        current_page: number;
        from: number | null;
        last_page: number;
        path: string;
        per_page: number;
        to: number | null;
        total: number;
    };
}
