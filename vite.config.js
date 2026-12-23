import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';
import { google } from 'laravel-vite-plugin/fonts';
import tailwindcss from '@tailwindcss/vite';

export default defineConfig({
    plugins: [
        laravel({
            input: ['resources/css/app.css', 'resources/js/app.js', 'resources/css/scene.css', 'resources/js/scene.js'],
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
                /* Pages with the scene; the layout asks for this alias in place of the one above. */
                google('Noto Serif Bengali', {
                    alias: 'noto-serif-bengali-scene',
                    weights: [600],
                    subsets: ['bengali', 'latin'],
                    preload: [{ weight: 600 }],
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
