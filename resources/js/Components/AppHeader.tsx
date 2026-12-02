import {
    Breadcrumb,
    BreadcrumbItem,
    BreadcrumbLink,
    BreadcrumbList,
    BreadcrumbPage,
    BreadcrumbSeparator,
} from '@/components/ui/breadcrumb';
import { Separator } from '@/components/ui/separator';
import { Sheet, SheetContent, SheetTrigger } from '@/components/ui/sheet';
import { Button } from '@/components/ui/button';
import { Bell, LogOut, Menu } from 'lucide-react';
import { Link, router, usePage } from '@inertiajs/react';

interface Props {
    collapsed: boolean;
    onToggle: () => void;
    sidebar?: React.ReactNode;
}

/**
 * Unread badge over the bell — `9+` keeps it a compact dot for
 * badge-hoarding users.
 */
function badgeLabel(count: number): string {
    return count > 9 ? '9+' : String(count);
}

export default function AppHeader({ onToggle, sidebar }: Props) {
    const { component } = usePage();
    const unreadCount = usePage().props.unread_notifications_count;

    const title = String(component).split('/').pop() || 'Home';

    return (
        <header className="sticky top-0 z-30 flex h-14 items-center gap-3 border-b bg-background px-4">
            <Sheet>
                <SheetTrigger asChild>
                    <Button variant="ghost" size="icon" className="lg:hidden">
                        <Menu className="h-5 w-5" />
                    </Button>
                </SheetTrigger>
                <SheetContent side="left" className="p-0 w-[240px]">
                    {sidebar}
                </SheetContent>
            </Sheet>

            <Button
                variant="ghost"
                size="icon"
                className="hidden lg:flex"
                onClick={onToggle}
            >
                <Menu className="h-5 w-5" />
            </Button>

            <Separator orientation="vertical" className="h-5" />

            <Breadcrumb>
                <BreadcrumbList>
                    <BreadcrumbItem>
                        <BreadcrumbLink href="/">Prospect</BreadcrumbLink>
                    </BreadcrumbItem>
                    <BreadcrumbSeparator />
                    <BreadcrumbItem>
                        <BreadcrumbPage>{title}</BreadcrumbPage>
                    </BreadcrumbItem>
                </BreadcrumbList>
            </Breadcrumb>

            <div className="ml-auto flex items-center gap-1">
                {/* In-app notifications bell (LEAD-04): the badge count is
                    the CONF-02 shared prop, refreshed on every Inertia
                    render — the mark-read redirect updates it for free. */}
                <Button variant="ghost" size="icon" asChild>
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

                {/* The header only renders inside AuthenticatedLayout, so the
                    user is always signed in here. */}
                <Button
                    variant="ghost"
                    size="sm"
                    className="gap-2 text-muted-foreground hover:text-foreground"
                    data-cy="logout-button"
                    onClick={() => router.post(route('logout'))}
                >
                    <LogOut className="h-4 w-4" />
                    <span>Sair</span>
                </Button>
            </div>
        </header>
    );
}
