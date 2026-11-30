import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';

export default defineConfig({
    // Relative URLs inside the built CSS (icon and font files). The app is served from
    // a sub-folder (/operation_siam/crm/public), so root-relative /build/... paths 404.
    base: './',
    plugins: [
        laravel({
            input: ['resources/js/app.js', 'resources/js/app-bridge.js'],
            refresh: true,
        }),
    ],
    css: {
        preprocessorOptions: {
            scss: {
                quietDeps: true,
                silenceDeprecations: ['import', 'global-builtin', 'color-functions', 'mixed-decls'],
            },
        },
    },
});
