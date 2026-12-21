import { cn } from '@/lib/utils';
import {
    Bot,
    ChevronLeft,
    ChevronRight,
    KanbanSquare,
    Settings,
    Sparkles,
    Users,
    type LucideIcon,
} from 'lucide-react';
import { Button } from '@/components/ui/button';
import {
    Tooltip,
    TooltipContent,
    TooltipTrigger,
} from '@/components/ui/tooltip';

interface NavItem {
    label: string;
    href: string;
    icon: LucideIcon;
    testId: string;
    exact?: boolean;
}

interface NavSection {
    title: string;
    items: NavItem[];
}

interface Props {
    collapsed: boolean;
    onToggle: () => void;
    /** Animated width shared with the layout column. */
    width: number;
}

/**
 * Inset spatial navigation panel. Floating rounded surface over the app
 * canvas; items are pills, the active one is a solid primary pill. When
 * collapsed, icons stay reachable and expose labels via tooltip.
 */
export default function AppSidebar({ collapsed, onToggle, width }: Props) {
    const navigation: NavSection[] = [
        {
            title: 'Vendas',
            items: [
                {
                    label: 'Agentes',
                    href: '/agentes',
                    icon: Bot,
                    testId: 'nav-agents',
                },
                {
                    label: 'Funil',
                    href: '/funnel',
                    icon: KanbanSquare,
                    testId: 'nav-funnel',
                },
                {
                    label: 'Leads',
                    href: '/leads',
                    icon: Sparkles,
                    testId: 'nav-leads',
                },
                {
                    label: 'Contatos',
                    href: '/contacts',
                    icon: Users,
                    testId: 'nav-contacts',
                },
            ],
        },
        {
            title: 'Geral',
            items: [
                {
                    label: 'Configurações',
                    href: '/configuracoes',
                    icon: Settings,
                    testId: 'nav-settings',
                },
            ],
        },
    ];

    function isActive(item: NavItem) {
        if (item.exact) {
            return window.location.pathname === item.href;
        }
        return (
            window.location.pathname === item.href ||
            window.location.pathname.startsWith(`${item.href}/`)
        );
    }

    return (
        <aside
            data-cy="app-sidebar"
            style={{ width }}
            className={cn(
                'm-3 hidden shrink-0 flex-col overflow-hidden rounded-3xl border border-sidebar-border bg-sidebar text-sidebar-foreground shadow-elevation-2 transition-colors lg:flex',
                collapsed && 'items-center',
            )}
        >
            <div
                className={cn(
                    'flex h-16 shrink-0 items-center gap-3 px-4',
                    collapsed && 'justify-center px-0',
                )}
            >
                <div className="grid size-9 shrink-0 place-items-center rounded-xl bg-primary text-sm font-bold text-primary-foreground">
                    P
                </div>
                {!collapsed && (
                    <span className="whitespace-nowrap text-[15px] font-semibold tracking-tight">
                        Prospect
                    </span>
                )}
            </div>

            <nav className="sidebar-scroll flex-1 space-y-5 overflow-y-auto px-3 py-3">
                {navigation.map((section) => (
                    <div key={section.title}>
                        {!collapsed && (
                            <h3 className="mb-1.5 px-3 text-[10px] font-semibold uppercase tracking-[0.14em] text-muted-foreground/70">
                                {section.title}
                            </h3>
                        )}
                        <div className="space-y-0.5">
                            {section.items.map((item) => {
                                const active = isActive(item);
                                const link = (
                                    <a
                                        key={item.testId}
                                        href={item.href}
                                        className={cn(
                                            'flex items-center gap-3 whitespace-nowrap rounded-full px-3.5 py-2.5 text-sm font-medium transition-colors',
                                            active
                                                ? 'bg-primary text-primary-foreground'
                                                : 'text-muted-foreground hover:bg-sidebar-accent hover:text-sidebar-foreground',
                                            collapsed && 'justify-center px-0',
                                        )}
                                    >
                                        <item.icon className="h-[18px] w-[18px] shrink-0" />
                                        {!collapsed && (
                                            <span>{item.label}</span>
                                        )}
                                    </a>
                                );

                                if (collapsed) {
                                    return (
                                        <Tooltip key={item.testId}>
                                            <TooltipTrigger asChild>
                                                <span data-cy={item.testId}>
                                                    {link}
                                                </span>
                                            </TooltipTrigger>
                                            <TooltipContent side="right">
                                                {item.label}
                                            </TooltipContent>
                                        </Tooltip>
                                    );
                                }

                                return (
                                    <span
                                        key={item.testId}
                                        data-cy={item.testId}
                                    >
                                        {link}
                                    </span>
                                );
                            })}
                        </div>
                    </div>
                ))}
            </nav>

            <div
                className={cn(
                    'shrink-0 border-t border-sidebar-border p-3',
                    collapsed && 'flex justify-center',
                )}
            >
                <Button
                    variant="ghost"
                    size="icon"
                    onClick={onToggle}
                    className="w-full rounded-full text-muted-foreground hover:text-sidebar-foreground"
                    aria-label={collapsed ? 'Expandir menu' : 'Recolher menu'}
                    data-cy="sidebar-toggle"
                >
                    {collapsed ? (
                        <ChevronRight className="h-4 w-4" />
                    ) : (
                        <ChevronLeft className="h-4 w-4" />
                    )}
                </Button>
            </div>
        </aside>
    );
}
