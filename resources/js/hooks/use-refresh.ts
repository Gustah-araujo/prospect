import { useCallback, useEffect, useRef, useState } from 'react';
import { router } from '@inertiajs/react';

/**
 * Inertia partial-reload helper for board screens: exposes a `refresh()`
 * action (with a `refreshing` flag) and optionally repeats it on an
 * interval. Ticks are skipped while the tab is hidden, so a background
 * board never spends requests — the next visible tick catches up.
 */
export function useRefresh(only: string[], intervalMs: number | null = null) {
    const [refreshing, setRefreshing] = useState(false);
    const onlyRef = useRef(only);

    useEffect(() => {
        onlyRef.current = only;
    }, [only]);

    const refresh = useCallback(() => {
        setRefreshing(true);

        router.reload({
            only: onlyRef.current,
            preserveScroll: true,
            onFinish: () => setRefreshing(false),
        });
    }, []);

    useEffect(() => {
        if (intervalMs === null) return;

        const interval = setInterval(() => {
            if (document.visibilityState !== 'visible') return;

            refresh();
        }, intervalMs);

        return () => clearInterval(interval);
    }, [intervalMs, refresh]);

    return { refresh, refreshing };
}
