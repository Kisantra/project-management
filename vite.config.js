import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';

export default defineConfig({
    // The chat imports its Markdown renderer only when opened.
    build: { rollupOptions: { preserveEntrySignatures: 'exports-only' } },
    plugins: [
        laravel({
            input: [
                'resources/css/app.css',
                'resources/js/app.js',
                'resources/js/kisantra-markdown.js',
                'resources/css/filament/admin/theme.css',
                'resources/js/filament-chart-js-plugins.js'
            ],
            refresh: [
                // ...refreshPaths,
                'app/Livewire/**',
            ],
        }),
    ],
});