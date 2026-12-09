import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';
import { google } from 'laravel-vite-plugin/fonts';
import tailwindcss from '@tailwindcss/vite';

export default defineConfig({
    plugins: [
        laravel({
            input: ['resources/css/app.css', 'resources/js/app.js'],
            refresh: true,
            fonts: [
                google('Noto Sans Bengali', {
                    weights: [400, 500, 600],
                    subsets: ['bengali', 'latin'],
                    preload: [{ weight: 400 }],
                }),
                google('Noto Serif Bengali', {
                    weights: [500],
                    subsets: ['bengali', 'latin'],
                    preload: [{ weight: 500 }],
                }),
            ],
        }),
        tailwindcss(),
    ],
    server: {
        watch: {
            ignored: ['**/storage/framework/views/**'],
        },
    },
});
