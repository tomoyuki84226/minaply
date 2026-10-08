import react from '@vitejs/plugin-react';
import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';

export default defineConfig({
    plugins: [
        laravel({
            input: ['resources/scss/app.scss', 'resources/js/app.tsx', 'resources/js/auth/login.ts'],
            refresh: true,
        }),
        react(),
    ],
    server: {
        host: '0.0.0.0',
        port: 5173,
        strictPort: true,
        origin: 'http://minaply.local:5173',
        allowedHosts: ['minaply.local'],
        cors: {
            origin: 'http://minaply.local',
        },
        hmr: {
            host: 'minaply.local',
            clientPort: 5173,
        },
        watch: {
            usePolling: true,
            interval: 300,
            ignored: ['**/node_modules/**', '**/storage/framework/views/**', '**/vendor/**'],
        },
    },
});
