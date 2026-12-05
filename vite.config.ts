import tailwindcss from '@tailwindcss/vite';
import react from '@vitejs/plugin-react';
import laravel from 'laravel-vite-plugin';
import os from 'node:os';
import { resolve } from 'node:path';
import { defineConfig, loadEnv } from 'vite';

function getLocalNetworkIp(): string | undefined {
    const interfaces = os.networkInterfaces();
    const preferred = ['en0', 'en1', 'en2', 'en3', 'en4', 'en5'];

    for (const name of preferred) {
        for (const iface of interfaces[name] ?? []) {
            if (iface.family === 'IPv4' && !iface.internal) {
                return iface.address;
            }
        }
    }

    for (const [name, list] of Object.entries(interfaces)) {
        if (name.startsWith('utun') || name.startsWith('bridge')) continue;
        for (const iface of list ?? []) {
            if (iface.family === 'IPv4' && !iface.internal) {
                return iface.address;
            }
        }
    }

    return undefined;
}

export default defineConfig(({ mode }) => {
    const env = loadEnv(mode, process.cwd(), ['APP_URL', 'VITE_DEV_HOST']);
    // Laravel uses the HMR host to write the asset URL in public/hot.
    const appHost = URL.canParse(env.APP_URL ?? '') ? new URL(env.APP_URL).hostname : 'localhost';
    const isLoopback = appHost === 'localhost' || appHost === '127.0.0.1';
    const devHost = env.VITE_DEV_HOST || (isLoopback ? getLocalNetworkIp() : undefined) || appHost;

    return {
        plugins: [
            laravel({
                input: ['resources/css/app.css', 'resources/js/app.tsx'],
                ssr: 'resources/js/ssr.tsx',
                refresh: true,
            }),
            react(),
            tailwindcss(),
        ],
        base: '/build/',
        server: {
            host: '0.0.0.0',
            cors: true,
            hmr: {
                host: devHost,
            },
        },
        esbuild: {
            jsx: 'automatic',
        },
        resolve: {
            alias: {
                'ziggy-js': resolve(__dirname, 'vendor/tightenco/ziggy'),
            },
        },
    };
});
