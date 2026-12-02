/**
 * Payload stored in the database-notification `data` column. The Potencial
 * notification fills every field; testing-seeded rows carry only
 * title/body.
 */
export interface AppNotificationData {
    title: string;
    body?: string;
    opportunity_id?: string;
    contact_name?: string;
}

/** Shape delivered by `NotificationResource` (notifications board props). */
export interface AppNotification {
    id: string; // UUID (notifications table)
    data: AppNotificationData;
    read_at: string | null;
    created_at: string;
}
