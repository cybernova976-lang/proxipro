import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';
import tailwindcss from '@tailwindcss/vite';
import { preparePdfTools } from './scripts/prepare-pdf-tools.mjs';

export default defineConfig({
    // Keep the Word parser's WASM and worker URLs relative to its own modules in dev.
    optimizeDeps: { exclude: ['@silurus/ooxml', '@silurus/ooxml-legacy-office'] },
    define: { __PDF_ASSETS__: JSON.stringify(preparePdfTools()) },
    plugins: [
        laravel({
            input: [
                'resources/css/app.css',
                'resources/sass/app.scss',
                'resources/js/app.js',
                'resources/js/pdf-word/index.js',
                'resources/js/pdf-editor/index.js',
                'resources/js/pdf-form/index.js',
                'resources/js/pdf-form/hub.js',
                'resources/js/purchase-reader.js',
                'resources/js/partner-statement.js',
                'resources/js/search-visibility.js',
                'resources/js/file-tools.js',
                'resources/js/scanner/index.js',
                'resources/js/word-image.js',
            ],
            refresh: true,
        }),
        tailwindcss(),
    ],
});
