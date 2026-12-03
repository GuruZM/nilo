// import { wayfinder } from '@laravel/vite-plugin-wayfinder';
import tailwindcss from '@tailwindcss/vite';
import react from '@vitejs/plugin-react';
import laravel from 'laravel-vite-plugin';
import { defineConfig, loadEnv } from 'vite';

export default defineConfig(({ mode }) => {
    const env = loadEnv(mode, process.cwd(), '');
    const hmrHost = env.APP_URL ? new URL(env.APP_URL).hostname : '127.0.0.1';

    return {
        server: {
            // Bind to all interfaces so the dev server is reachable from a
            // device on the local network (e.g. a mobile simulator/emulator
            // or physical device). Set APP_URL in .env to your machine's LAN
            // IP (e.g. http://192.168.1.50:8000) to test that way.
            host: true,
            hmr: {
                host: hmrHost,
            },
        },
        plugins: [
            laravel({
                input: ['resources/css/app.css', 'resources/js/app.tsx'],
                ssr: 'resources/js/ssr.tsx',
                refresh: true,
            }),
            react(),
            tailwindcss(),
            // wayfinder({
            //     formVariants: true,
            // }),
        ],
        esbuild: {
            jsx: 'automatic',
        },
    };
});
