import { Check, CheckCheck } from 'lucide-react';
import { router } from '@inertiajs/react';

import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import type { AppNotification } from '@/types/notification';

interface Props {
    /** Unread notifications, newest first (backend ordering). */
    unread: AppNotification[];
    /** Up to the ten most recent read notifications, newest first. */
    read: AppNotification[];
}

/**
 * Formats `created_at` as "dd/mm/yyyy hh:mm".
 */
function formatCreatedAt(isoDate: string): string {
    const date = new Date(isoDate);
    const day = String(date.getDate()).padStart(2, '0');
    const month = String(date.getMonth() + 1).padStart(2, '0');
    const hours = String(date.getHours()).padStart(2, '0');
    const minutes = String(date.getMinutes()).padStart(2, '0');
    return `${day}/${month}/${date.getFullYear()} ${hours}:${minutes}`;
}

/**
 * One notification row: title + body + timestamp; unread rows carry the
 * "marcar como lida" action.
 */
function NotificationItem({
    notification,
    onMarkRead,
}: {
    notification: AppNotification;
    onMarkRead?: (id: string) => void;
}) {
    return (
        <Card data-cy="notification-item" className="py-0">
            <CardContent className="flex items-start justify-between gap-3 p-4">
                <div className="min-w-0">
                    <p className="text-sm font-semibold">
                        {notification.data.title}
                    </p>
                    {notification.data.body && (
                        <p className="mt-0.5 text-sm text-muted-foreground">
                            {notification.data.body}
                        </p>
                    )}
                    <p className="mt-1 text-xs text-muted-foreground">
                        {formatCreatedAt(notification.created_at)}
                    </p>
                </div>
                {onMarkRead && (
                    <Button
                        variant="outline"
                        size="xs"
                        className="shrink-0 gap-1"
                        onClick={() => onMarkRead(notification.id)}
                        data-cy="notification-read-button"
                    >
                        <Check className="size-3" />
                        Marcar como lida
                    </Button>
                )}
            </CardContent>
        </Card>
    );
}

/**
 * Notifications page (LEAD-04): unread first — what the bell badge counts —
 * followed by the recent read ones. Mutations redirect back to this page,
 * so fresh props (and the shared badge count) arrive for free.
 */
export default function NotificationsIndex({ unread, read }: Props) {
    function markRead(id: string): void {
        router.post(
            route('notifications.read', { notification: id }),
            {},
            { preserveScroll: true },
        );
    }

    function markAllRead(): void {
        router.post(
            route('notifications.read-all'),
            {},
            {
                preserveScroll: true,
            },
        );
    }

    return (
        <AuthenticatedLayout>
            <div data-cy="notifications-page" className="space-y-6">
                <div className="flex items-center justify-between gap-3">
                    <h1 className="text-3xl font-bold tracking-tight">
                        Notificações
                    </h1>
                    {unread.length > 0 && (
                        <Button
                            variant="outline"
                            size="sm"
                            className="gap-1.5"
                            onClick={markAllRead}
                            data-cy="read-all-button"
                        >
                            <CheckCheck className="h-4 w-4" />
                            Marcar todas como lidas
                        </Button>
                    )}
                </div>

                <section className="space-y-2">
                    <h2 className="text-sm font-medium text-muted-foreground">
                        Não lidas
                    </h2>
                    {unread.length === 0 ? (
                        <p
                            data-cy="unread-empty"
                            className="text-sm text-muted-foreground"
                        >
                            Você não tem notificações não lidas. 🎉
                        </p>
                    ) : (
                        <ul className="space-y-2">
                            {unread.map((notification) => (
                                <li key={notification.id}>
                                    <NotificationItem
                                        notification={notification}
                                        onMarkRead={markRead}
                                    />
                                </li>
                            ))}
                        </ul>
                    )}
                </section>

                {read.length > 0 && (
                    <section className="space-y-2">
                        <h2 className="text-sm font-medium text-muted-foreground">
                            Lidas recentemente
                        </h2>
                        <ul className="space-y-2">
                            {read.map((notification) => (
                                <li key={notification.id}>
                                    <NotificationItem
                                        notification={notification}
                                    />
                                </li>
                            ))}
                        </ul>
                    </section>
                )}
            </div>
        </AuthenticatedLayout>
    );
}
