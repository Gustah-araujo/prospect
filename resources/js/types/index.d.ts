import type { Theme } from './theme';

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
        /** WA-02: WhatsApp orchestration flags shared with every page. */
        whatsapp: {
            phone_override_configured: boolean;
        };
        /** Interface theme preference (light/dark/system). */
        theme: Theme;
        status: string | null;
        flash?: {
            success?: string;
            error?: string;
        };
    }
}

export {};
