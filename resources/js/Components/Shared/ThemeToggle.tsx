import { Check, Monitor, Moon, Sun, type LucideIcon } from 'lucide-react';
import { router, usePage } from '@inertiajs/react';

import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuLabel,
    DropdownMenuSeparator,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { Button } from '@/components/ui/button';
import type { Theme } from '@/types/theme';

const OPTIONS: Array<{ value: Theme; label: string; icon: LucideIcon }> = [
    { value: 'light', label: 'Claro', icon: Sun },
    { value: 'dark', label: 'Escuro', icon: Moon },
    { value: 'system', label: 'Sistema', icon: Monitor },
];

function isDark(theme: Theme): boolean {
    if (theme === 'system') {
        return window.matchMedia('(prefers-color-scheme: dark)').matches;
    }

    return theme === 'dark';
}

function applyTheme(theme: Theme): void {
    const root = document.documentElement;
    const dark = isDark(theme);

    root.classList.toggle('dark', dark);
    root.style.colorScheme = dark ? 'dark' : 'light';
}

/**
 * Theme preference switch (light / dark / system). Applies the choice
 * immediately on the document element and persists it on the user record;
 * the server then re-renders `<html class="dark">` on the next visit.
 */
export default function ThemeToggle() {
    const { theme } = usePage().props;
    const current: Theme = theme ?? 'system';
    const CurrentIcon =
        OPTIONS.find((option) => option.value === current)?.icon ?? Monitor;

    function select(next: Theme): void {
        applyTheme(next);
        router.post(
            route('theme.update'),
            { theme: next },
            {
                preserveScroll: true,
            },
        );
    }

    return (
        <DropdownMenu>
            <DropdownMenuTrigger asChild>
                <Button
                    variant="ghost"
                    size="icon"
                    data-cy="theme-toggle"
                    aria-label="Tema"
                >
                    <CurrentIcon className="h-5 w-5" />
                </Button>
            </DropdownMenuTrigger>
            <DropdownMenuContent align="end" className="w-44">
                <DropdownMenuLabel>Tema</DropdownMenuLabel>
                <DropdownMenuSeparator />
                {OPTIONS.map((option) => (
                    <DropdownMenuItem
                        key={option.value}
                        data-cy={`theme-option-${option.value}`}
                        onSelect={() => select(option.value)}
                        className="cursor-pointer justify-between"
                    >
                        <span className="flex items-center gap-2">
                            <option.icon className="h-4 w-4" />
                            {option.label}
                        </span>
                        {current === option.value && (
                            <Check className="h-4 w-4" />
                        )}
                    </DropdownMenuItem>
                ))}
            </DropdownMenuContent>
        </DropdownMenu>
    );
}
