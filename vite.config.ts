import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';
import react from '@vitejs/plugin-react';
import tailwindcss from '@tailwindcss/vite';
import { bunny } from 'laravel-vite-plugin/fonts';

export default defineConfig({
    // dragula references Node's `global` (touchy/getScroll helpers). Browsers
    // don't define it, and since Pages are eagerly bundled the ReferenceError
    // crashes the WHOLE app at module init (uncaught in every page). Mapping
    // it to globalThis is a build-config polyfill — no app code touched.
    // Discovered by the T16 funnel E2E suite (F1 smoke).
    define: {
        global: 'globalThis',
    },
    plugins: [
        laravel({
            input: ['resources/css/app.css', 'resources/js/app.tsx'],
            refresh: true,
            fonts: [
                bunny('Instrument Sans', {
                    weights: [400, 500, 600],
                }),
            ],
        }),
        react(),
        tailwindcss(),
    ],
    server: {
        watch: {
            ignored: ['**/storage/framework/views/**'],
        },
    },
    resolve: {
        alias: {
            '@': '/resources/js',
        },
    },
});
