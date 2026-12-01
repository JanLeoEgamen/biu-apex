import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';

export default defineConfig({
    plugins: [
        laravel({
            // Each CRUD page is its own module (resources/js/pages/*), loaded by its view with @vite,
            // so the table library is only downloaded on pages that show a table.
            input: [
                'resources/css/app.css',
                'resources/js/app.js',
                'resources/js/pages/users.js',
                'resources/js/pages/roles.js',
                'resources/js/pages/syncs.js',
                'resources/js/pages/schedules.js',
                'resources/js/pages/audit-logs.js',
            ],
            refresh: true,
        }),
    ],
});
