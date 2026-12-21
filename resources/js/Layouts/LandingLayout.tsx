import type { PropsWithChildren } from 'react';
import { Link } from '@inertiajs/react';

import { Button } from '@/components/ui/button';
import ThemeToggle from '@/Components/Shared/ThemeToggle';

/**
 * Standalone marketing chrome for the public landing page (`/lp`).
 * Shares nothing with the authenticated app (no sidebar/header): a
 * floating blurred bar over a full-bleed page, with anchor navigation
 * and a footer.
 */
export default function LandingLayout({ children }: PropsWithChildren) {
    return (
        <div className="app-canvas flex min-h-screen flex-col bg-background text-foreground">
            <header
                data-cy="landing-header"
                className="fixed inset-x-0 top-4 z-50 mx-auto w-[calc(100%-2rem)] max-w-6xl"
            >
                <div className="glass flex h-14 items-center justify-between gap-4 rounded-3xl px-4">
                    <Link
                        href={route('landing')}
                        className="flex items-center gap-2.5"
                        data-cy="landing-logo"
                    >
                        <span className="flex size-8 items-center justify-center rounded-lg bg-primary text-sm font-bold text-primary-foreground">
                            P
                        </span>
                        <span className="text-base font-semibold tracking-tight">
                            Prospect
                        </span>
                    </Link>

                    <nav className="hidden items-center gap-7 text-sm font-medium text-muted-foreground md:flex">
                        <a
                            href="#como-funciona"
                            className="transition-colors hover:text-foreground"
                        >
                            Como funciona
                        </a>
                        <a
                            href="#planos"
                            className="transition-colors hover:text-foreground"
                        >
                            Planos
                        </a>
                        <a
                            href="#faq"
                            className="transition-colors hover:text-foreground"
                        >
                            FAQ
                        </a>
                    </nav>

                    <div className="flex items-center gap-2">
                        <ThemeToggle />
                        <Button asChild variant="ghost" size="sm">
                            <Link
                                href={route('login')}
                                data-cy="landing-login-link"
                            >
                                Entrar
                            </Link>
                        </Button>
                        <Button asChild size="sm">
                            <Link
                                href={route('register')}
                                data-cy="landing-cta"
                            >
                                Começar grátis
                            </Link>
                        </Button>
                    </div>
                </div>
            </header>

            <main className="flex-1">{children}</main>

            <footer className="border-t">
                <div className="mx-auto flex max-w-6xl flex-col items-center justify-between gap-2 px-4 py-10 text-sm text-muted-foreground md:flex-row">
                    <p>
                        © {new Date().getFullYear()} Prospect. Todos os direitos
                        reservados.
                    </p>
                    <div className="flex items-center gap-5">
                        <a href="#planos" className="hover:text-foreground">
                            Planos
                        </a>
                        <a href="#faq" className="hover:text-foreground">
                            FAQ
                        </a>
                        <a href="#" className="hover:text-foreground">
                            Privacidade
                        </a>
                    </div>
                </div>
            </footer>
        </div>
    );
}
