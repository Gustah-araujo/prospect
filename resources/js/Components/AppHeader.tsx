import { Bell, LogOut } from 'lucide-react';
import { Link, router, usePage } from '@inertiajs/react';

import { Button } from '@/components/ui/button';
import ThemeToggle from '@/Components/Shared/ThemeToggle';

/**
 * Unread badge over the bell — `9+` keeps it a compact dot for
 * badge-hoarding users.
 */
function badgeLabel(count: number): string {
    return count > 9 ? '9+' : String(count);
}

function initials(name: string): string {
    const parts = name.trim().split(/\s+/);

    return parts
        .slice(0, 2)
        .map((part) => part.charAt(0).toUpperCase())
        .join('');
}

const SECTION_LABELS: Record<string, string> = {
    agentes: 'Agentes',
    funnel: 'Funil',
    leads: 'Leads',
    contacts: 'Contatos',
    configuracoes: 'Configurações',
    onboarding: 'Onboarding',
    notificacoes: 'Notificações',
    testing: 'Simulador de leads',
};

function pageTitle(url: string): string {
    const slug = url.split('?')[0].split('/').filter(Boolean)[0] ?? '';

    return SECTION_LABELS[slug] ?? 'Prospect';
}

/**
 * Floating header: breadcrumb pill on the left (wayfinding), theme switch,
 * notifications and account actions on the right. No opaque bar — content
 * scrolls underneath and the pills keep their own material.
 */
export default function AppHeader() {
    const page = usePage();
    const { auth, unread_notifications_count: unreadCount } = page.props;

    const title = pageTitle(page.url);

    return (
        <header className="sticky top-0 z-30 flex items-center gap-2 px-3 pt-3 sm:px-5 lg:px-6">
            <span
                data-cy="app-breadcrumb"
                className="glass hidden items-center gap-2 rounded-full px-3.5 py-2 text-sm text-muted-foreground md:flex"
            >
                <b className="font-semibold text-foreground">Prospect</b>
                <span aria-hidden>/</span>
                <span>{title}</span>
            </span>

            <span className="glass flex items-center gap-2 rounded-full py-1.5 pl-1.5 pr-3 md:hidden">
                <span className="grid size-7 place-items-center rounded-full bg-primary text-[11px] font-bold text-primary-foreground">
                    P
                </span>
                <span className="text-sm font-semibold">{title}</span>
            </span>

            <div className="ml-auto flex items-center gap-1.5">
                <ThemeToggle />

                <Button
                    variant="ghost"
                    size="icon"
                    asChild
                    className="rounded-full text-muted-foreground hover:text-foreground"
                >
                    <Link
                        href={route('notifications.index')}
                        aria-label="Notificações"
                        data-cy="notifications-bell"
                        className="relative"
                    >
                        <Bell className="h-5 w-5" />
                        {unreadCount > 0 && (
                            <span
                                data-cy="notifications-badge"
                                className="absolute -right-1 -top-1 flex h-4 min-w-4 items-center justify-center rounded-full bg-primary px-1 text-[10px] font-semibold leading-none text-primary-foreground"
                            >
                                {badgeLabel(unreadCount)}
                            </span>
                        )}
                    </Link>
                </Button>

                <span
                    data-cy="user-chip"
                    className="glass hidden items-center gap-2 rounded-full py-1 pl-1 pr-3 sm:flex"
                >
                    <span className="grid size-7 place-items-center rounded-full bg-gradient-to-br from-primary to-accent text-[11px] font-bold text-primary-foreground">
                        {auth.user ? initials(auth.user.name) : '—'}
                    </span>
                    <span className="max-w-28 truncate text-sm font-medium">
                        {auth.user?.name}
                    </span>
                </span>

                <Button
                    variant="ghost"
                    size="sm"
                    className="gap-2 rounded-full text-muted-foreground hover:text-foreground"
                    data-cy="logout-button"
                    onClick={() => router.post(route('logout'))}
                >
                    <LogOut className="h-4 w-4" />
                    <span className="hidden sm:inline">Sair</span>
                </Button>
            </div>
        </header>
    );
}
