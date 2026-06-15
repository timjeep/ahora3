import inertia from '@inertiajs/vite';
import laravelVueI18n from 'laravel-vue-i18n/vite';
import { wayfinder } from '@laravel/vite-plugin-wayfinder';
import tailwindcss from '@tailwindcss/vite';
import vue from '@vitejs/plugin-vue';
import laravel from 'laravel-vite-plugin';
import { bunny } from 'laravel-vite-plugin/fonts';
import { defineConfig } from 'vite';

export default defineConfig({
    plugins: [
        laravel({
            input: ['resources/css/app.css', 'resources/js/app.ts'],
            refresh: true,
            fonts: [
                bunny('Instrument Sans', {
                    weights: [400, 500, 600],
                }),
            ],
        }),
        inertia(),
        tailwindcss(),
        vue({
            template: {
                transformAssetUrls: {
                    base: null,
                    includeAbsolute: false,
                },
            },
        }),
        laravelVueI18n(),
        wayfinder({
            formVariants: true,
        }),
    ],
    server: {
        host: '0.0.0.0',
        port: 5173,
        strictPort: true,
      
        allowedHosts: ['vite.tower.localhost'],
      
        cors: {
          origin: 'http://tower.localhost',
          credentials: true,
        },
      
        origin: 'http://vite.tower.localhost',
      
        hmr: {
          host: 'vite.tower.localhost',
          clientPort: 80,
          protocol: 'ws',
        },
      
        watch: {
          usePolling: true,
          interval: 250,
        },
      },
});
