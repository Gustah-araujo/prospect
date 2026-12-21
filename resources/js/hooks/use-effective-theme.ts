import { useEffect, useState } from 'react';
import { usePage } from '@inertiajs/react';

/**
 * Resolves the effective color scheme (`system` delegates to the OS media
 * query). Used to configure third-party chrome such as the toast renderer.
 */
export function useEffectiveTheme(): 'light' | 'dark' {
    const { theme } = usePage().props;
    const [systemDark, setSystemDark] = useState(false);

    useEffect(() => {
        const query = window.matchMedia('(prefers-color-scheme: dark)');
        const update = (): void => setSystemDark(query.matches);

        update();
        query.addEventListener('change', update);

        return () => query.removeEventListener('change', update);
    }, []);

    if (theme === 'light') {
        return 'light';
    }

    if (theme === 'dark') {
        return 'dark';
    }

    return systemDark ? 'dark' : 'light';
}
