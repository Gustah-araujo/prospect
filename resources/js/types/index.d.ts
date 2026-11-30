declare module '@inertiajs/core' {
    interface PageProps {
        auth: {
            user: {
                name: string;
                email: string;
            } | null;
        };
        status: string | null;
        flash?: {
            success?: string;
            error?: string;
        };
    }
}

export {};
