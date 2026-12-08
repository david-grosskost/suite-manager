import inertia from '@inertiajs/vite';
import { wayfinder } from '@laravel/vite-plugin-wayfinder';
import vue from '@vitejs/plugin-vue';
import laravel from 'laravel-vite-plugin';
import i18n from 'laravel-vue-i18n/vite';
import { defineConfig, loadEnv } from 'vite';

export default defineConfig(({ mode }) => {
    // Address of the app (APP_HOST in .env). In local, Vite runs in its own
    // container, served by the reverse proxy on https://vite-<APP_HOST>.
    const appHost = loadEnv(mode, process.cwd(), '').APP_HOST ?? 'localhost';
    const viteHost = `vite-${appHost}`;

    return {
        plugins: [
            laravel({
                input: ['resources/js/app.ts'],
                refresh: true,
            }),
            // Client rendering only: no server-side rendering (SSR) to run.
            inertia({ ssr: false }),
            vue({
                template: {
                    transformAssetUrls: {
                        base: null,
                        includeAbsolute: false,
                    },
                },
            }),
            // lang/fr/*.php → lang/php_fr.json, read by laravel-vue-i18n.
            i18n(),
            // Typed routes in resources/js/{actions,routes,wayfinder} (php artisan).
            wayfinder({ formVariants: true }),
        ],
        server: {
            host: '0.0.0.0',
            port: 5173,
            strictPort: true,
            // The pages (https://<APP_HOST>) load the assets from this address,
            // written to public/hot for Laravel.
            origin: `https://${viteHost}`,
            allowedHosts: [viteHost],
            cors: { origin: `https://${appHost}` },
            // Hot reload websocket, through Traefik on port 443.
            hmr: { host: viteHost, protocol: 'wss', clientPort: 443 },
            watch: {
                // The project is mounted from Windows: file events do not
                // reach the container, Vite has to look for changes.
                usePolling: true,
                interval: 300,
                ignored: ['**/vendor/**', '**/storage/**', '**/.claude/**', '**/.tools/**'],
            },
        },
    };
});
