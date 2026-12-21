import { TooltipProvider } from '@/components/ui/tooltip';
import AppSidebar from '@/Components/AppSidebar';
import AppHeader from '@/Components/AppHeader';
import MobileTabBar from '@/Components/Shared/MobileTabBar';
import { useFlashToasts } from '@/hooks/use-flash-toasts';
import { useSpring } from '@/hooks/use-spring';
import { useEffect, useCallback, useState } from 'react';
import { Toaster } from 'sonner';
import { useEffectiveTheme } from '@/hooks/use-effective-theme';

interface Props {
    children: React.ReactNode;
}

const COLLAPSED_WIDTH = 84;
const EXPANDED_WIDTH = 250;

export default function AuthenticatedLayout({ children }: Props) {
    useFlashToasts();
    const [collapsed, setCollapsed] = useState(false);
    const [sidebarWidth, setSidebarWidth] = useSpring(EXPANDED_WIDTH);
    const effectiveTheme = useEffectiveTheme();

    const toggleCollapsed = useCallback(() => {
        setCollapsed((prev) => !prev);
    }, []);

    // Sidebar width is one animated value so the panel and the content
    // column stay glued together during the collapse (no jump).
    useEffect(() => {
        setSidebarWidth(collapsed ? COLLAPSED_WIDTH : EXPANDED_WIDTH);
    }, [collapsed, setSidebarWidth]);

    // Radix UI (and similar libraries) can leave a scroll-lock on <body>
    // after a Dialog closes (pointer-events: none + data-scroll-locked),
    // which blocks all mouse interactions. Permanently observe <body> and
    // clear any scroll-lock the moment it appears.
    useEffect(() => {
        const clear = (): void => {
            // Only clear pointer-events when Radix reports no open dialogs.
            // Radix uses data-scroll-locked as a counter (absent/0 = no dialogs).
            // We must NOT remove data-scroll-locked itself — Radix manages it.
            const scrollLocked =
                document.body.getAttribute('data-scroll-locked');
            if (!scrollLocked || scrollLocked === '0') {
                document.body.style.removeProperty('pointer-events');
            }
        };

        const observer = new MutationObserver(clear);
        observer.observe(document.body, {
            attributes: true,
            attributeFilter: ['style', 'data-scroll-locked'],
        });

        // Also clear on initial mount
        clear();

        return () => observer.disconnect();
    }, []);

    return (
        <TooltipProvider delayDuration={200}>
            <div className="app-canvas min-h-dvh bg-background text-foreground">
                <div className="flex min-h-dvh">
                    <AppSidebar
                        collapsed={collapsed}
                        onToggle={toggleCollapsed}
                        width={sidebarWidth}
                    />

                    <div className="flex min-w-0 flex-1 flex-col">
                        <AppHeader />
                        <main className="flex-1 px-3 pb-28 pt-5 sm:px-5 lg:px-6 lg:pb-8">
                            {children}
                        </main>
                    </div>
                </div>

                <MobileTabBar />
            </div>
            <Toaster position="top-right" closeButton theme={effectiveTheme} />
        </TooltipProvider>
    );
}
