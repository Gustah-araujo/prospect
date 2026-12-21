import {
    Bot,
    KanbanSquare,
    Settings,
    Sparkles,
    Users,
    type LucideIcon,
} from 'lucide-react';
import { Link, usePage } from '@inertiajs/react';

import { cn } from '@/lib/utils';

interface Tab {
    label: string;
    href: string;
    icon: LucideIcon;
    testId: string;
    exact?: boolean;
}

const TABS: Tab[] = [
    { label: 'Agentes', href: '/agentes', icon: Bot, testId: 'agents' },
    { label: 'Funil', href: '/funnel', icon: KanbanSquare, testId: 'funnel' },
    { label: 'Leads', href: '/leads', icon: Sparkles, testId: 'leads' },
    { label: 'Contatos', href: '/contacts', icon: Users, testId: 'contacts' },
    {
        label: 'Ajustes',
        href: '/configuracoes',
        icon: Settings,
        testId: 'settings',
    },
];

function isActive(tab: Tab, path: string): boolean {
    if (tab.exact) {
        return path === tab.href;
    }

    return path === tab.href || path.startsWith(`${tab.href}/`);
}

/**
 * Bottom navigation for small screens — the spatial sidebar collapses into
 * a floating glass tab bar instead of an off-canvas sheet.
 */
export default function MobileTabBar() {
    const { url } = usePage();
    const path = url.split('?')[0];

    return (
        <nav
            className="fixed inset-x-3 bottom-3 z-40 lg:hidden"
            style={{ paddingBottom: 'env(safe-area-inset-bottom)' }}
            aria-label="Navegação principal"
        >
            <div className="glass flex items-center justify-around rounded-3xl px-1.5 py-1.5 shadow-elevation-2">
                {TABS.map((tab) => {
                    const active = isActive(tab, path);

                    return (
                        <Link
                            key={tab.testId}
                            href={tab.href}
                            data-cy={`mobile-tab-${tab.testId}`}
                            className={cn(
                                'flex flex-1 flex-col items-center gap-1 rounded-2xl px-1 py-2 text-[10px] font-semibold transition-colors',
                                active
                                    ? 'bg-primary text-primary-foreground'
                                    : 'text-muted-foreground hover:text-foreground',
                            )}
                        >
                            <tab.icon className="h-5 w-5" />
                            {tab.label}
                        </Link>
                    );
                })}
            </div>
        </nav>
    );
}
