import type { PropsWithChildren } from 'react';

import ThemeToggle from '@/Components/Shared/ThemeToggle';

interface GuestLayoutProps {
    status?: string;
}

/**
 * Centered spatial card over the tinted canvas. Used by the auth screens
 * (login, register, password reset, e-mail verification). The theme switch
 * stays available so guests can preview both surfaces.
 */
export default function GuestLayout({
    status,
    children,
}: PropsWithChildren<GuestLayoutProps>) {
    return (
        <div className="app-canvas relative flex min-h-dvh items-center justify-center overflow-hidden bg-background p-4 text-foreground">
            <div className="absolute right-4 top-4">
                <ThemeToggle />
            </div>

            <div className="w-full max-w-md">
                <div className="mb-6 flex items-center justify-center gap-2.5">
                    <span className="grid size-9 place-items-center rounded-xl bg-primary text-base font-bold text-primary-foreground shadow-elevation-1">
                        P
                    </span>
                    <span className="text-lg font-semibold tracking-tight">
                        Prospect
                    </span>
                </div>

                {status && (
                    <div
                        data-cy="guest-status"
                        className="mb-4 rounded-2xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm font-medium text-emerald-700 dark:border-emerald-900/40 dark:bg-emerald-900/20 dark:text-emerald-300"
                    >
                        {status}
                    </div>
                )}

                <main className="rounded-[28px] border border-border bg-card p-6 shadow-elevation-2 sm:p-8">
                    {children}
                </main>
            </div>
        </div>
    );
}
