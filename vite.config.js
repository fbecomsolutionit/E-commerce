import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';
import tailwindcss from '@tailwindcss/vite';

export default defineConfig({
    plugins: [
        laravel({
            // app.css = shop, panel.css = admin, print.css = fonts for printed pages.
            // Fonts live in resources/fonts and are self-hosted from /build (no third-party font CDN).
            input: [
                'resources/css/app.css',
                'resources/css/panel.css',
                'resources/css/print.css',
                'resources/js/app.js',
                'resources/fonts/open-sans-400-latin.woff2',
                'resources/fonts/open-sans-600-latin.woff2',
                'resources/fonts/hind-siliguri-400-bengali.woff2',
            ],
            refresh: true,
        }),
        tailwindcss(),
    ],
    build: {
        // Every font stays its own file, so a page downloads only the weights and scripts it shows.
        assetsInlineLimit: 0,
    },
    server: {
        watch: {
            ignored: ['**/storage/framework/views/**'],
        },
    },
});
