import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';
import { bunny } from 'laravel-vite-plugin/fonts';
import tailwindcss from '@tailwindcss/vite';
import vue from '@vitejs/plugin-vue';

export default defineConfig({
    plugins: [
        laravel({
            input: ['resources/css/app.css', 'resources/js/app.js'],
            refresh: true,
            fonts: [
                bunny('Poppins', {
                    weights: [400, 500, 600, 700],
                }),
            ],
        }),
        tailwindcss(),
        vue(),
    ],
    resolve: {
        // The shared UI kit (@cscro8/ui, linked from ../csc-ui) imports Vue and
        // Inertia but carries no copy: resolve them from this app, so the page
        // has exactly one Vue.
        dedupe: ['vue', '@inertiajs/vue3'],
        // node_modules/@cscro8/ui is a symlink to ../csc-ui, which has no
        // node_modules of its own. Without this, Vite resolves imports from
        // the symlink's real path and misses this app's node_modules when
        // looking up csc-ui's own dependencies (e.g. @vuepic/vue-datepicker).
        preserveSymlinks: true,
    },
    server: {
        host: 'localhost',
        fs: {
            // Serve the linked kit's files in development.
            allow: ['.', '../csc-ui'],
        },
        watch: {
            ignored: ['**/storage/framework/views/**'],
        },
    },
});
