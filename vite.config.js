import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';
import tailwindcss from '@tailwindcss/vite';
import { preparePdfTools } from './scripts/prepare-pdf-tools.mjs';

export default defineConfig({
    define: { __PDF_ASSETS__: JSON.stringify(preparePdfTools()) },
    plugins: [
        laravel({
            input: [
                'resources/css/app.css',
                'resources/sass/app.scss',
                'resources/js/app.js',
                'resources/js/pdf-word/index.js',
                'resources/js/pdf-editor/index.js',
                'resources/js/file-tools.js',
            ],
            refresh: true,
        }),
        tailwindcss(),
    ],
});
