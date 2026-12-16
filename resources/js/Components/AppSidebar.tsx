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
import { Separator } from '@/components/ui/separator';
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
}

export default function AppSidebar({ collapsed, onToggle }: Props) {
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
            className={cn(
                'fixed inset-y-0 left-0 z-40 flex flex-col bg-sidebar text-sidebar-foreground border-r border-sidebar-border transition-all duration-300',
                collapsed ? 'w-[68px]' : 'w-[240px]',
            )}
        >
            <div
                className={cn(
                    'flex items-center h-14 px-4 border-b border-sidebar-border',
                    collapsed ? 'justify-center' : 'gap-3',
                )}
            >
                {!collapsed && (
                    <>
                        <div className="flex h-8 w-8 items-center justify-center rounded-lg bg-sidebar-primary text-sidebar-primary-foreground font-bold text-sm">
                            P
                        </div>
                        <span className="font-semibold tracking-tight">
                            Prospect
                        </span>
                    </>
                )}
                {collapsed && (
                    <div className="flex h-8 w-8 items-center justify-center rounded-lg bg-sidebar-primary text-sidebar-primary-foreground font-bold text-sm">
                        P
                    </div>
                )}
            </div>

            <nav className="flex-1 overflow-y-auto py-3 px-2 sidebar-scroll">
                {navigation.map((section) => (
                    <div key={section.title} className="mb-4">
                        {!collapsed && (
                            <h3 className="mb-1 px-3 text-[10px] font-semibold uppercase tracking-wider text-sidebar-foreground/40">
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
                                            'flex items-center gap-3 rounded-lg px-3 py-2 text-sm font-medium transition-colors',
                                            active
                                                ? 'bg-sidebar-accent text-sidebar-accent-foreground'
                                                : 'text-sidebar-foreground/60 hover:bg-sidebar-accent/50 hover:text-sidebar-foreground',
                                            collapsed && 'justify-center px-2',
                                        )}
                                    >
                                        <item.icon className="h-4 w-4 shrink-0" />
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
                                            <TooltipContent
                                                side="right"
                                                className="flex items-center gap-2"
                                            >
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

            <Separator className="bg-sidebar-border" />

            <div className="p-3">
                <Button
                    variant="ghost"
                    size="icon"
                    className={cn(
                        'mt-2 w-full text-sidebar-foreground/50 hover:text-sidebar-foreground hover:bg-sidebar-accent/50',
                        collapsed && 'mt-1',
                    )}
                    onClick={onToggle}
                >
                    {collapsed ? (
                        <ChevronRight className="h-4 w-4 shrink-0" />
                    ) : (
                        <ChevronLeft className="h-4 w-4 shrink-0" />
                    )}
                </Button>
            </div>
        </aside>
    );
}
