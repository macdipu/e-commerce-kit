import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';
import { bunny } from 'laravel-vite-plugin/fonts';
import tailwindcss from '@tailwindcss/vite';

export default defineConfig({
    plugins: [
        laravel({
            input: ['resources/css/app.css', 'resources/js/app.js'],
            refresh: true,
            // Fonts are downloaded at build time and self-hosted from /build,
            // so visitors never load anything from a third-party font CDN.
            // Open Sans for Latin text, Hind Siliguri for Bangla.
            fonts: [
                bunny('Open Sans', {
                    variable: '--font-open',
                    weights: [400, 500, 600, 700],
                    subsets: ['latin'],
                    display: 'swap',
                }),
                // Inter for the admin panel.
                bunny('Inter', {
                    variable: '--font-inter',
                    weights: [400, 500, 600, 700],
                    subsets: ['latin'],
                    display: 'swap',
                }),
                bunny('Hind Siliguri', {
                    variable: '--font-hind',
                    weights: [400, 500, 600, 700],
                    subsets: ['bengali', 'latin'],
                    display: 'swap',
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
