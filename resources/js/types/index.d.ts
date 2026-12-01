declare module '@inertiajs/core' {
    interface PageProps {
        auth: {
            user: {
                name: string;
                email: string;
            } | null;
        };
        /** CONF-02: read-only gate state shared with every page. */
        agent_config: {
            complete: boolean;
        };
        unread_notifications_count: number;
        status: string | null;
        flash?: {
            success?: string;
            error?: string;
        };
    }
}

export {};
