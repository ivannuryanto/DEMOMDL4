import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';
import tailwindcss from '@tailwindcss/vite';

export default defineConfig({
    envDir: '../',
    build: {
        emptyOutDir: true,
        rollupOptions: {
            output: {
                assetFileNames: 'assets/[name][extname]',
                chunkFileNames: 'assets/[name].js',
                entryFileNames: 'assets/[name].js',
            },
        },
    },
    plugins: [
        laravel({
            input: ['js/app.js'],
            publicDirectory: '../public',
            refresh: ['index.html', '../routes/**/*.php'],
        }),
        tailwindcss(),
    ],
});
