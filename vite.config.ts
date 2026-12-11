import vue from '@vitejs/plugin-vue';
import autoprefixer from 'autoprefixer';
import laravel from 'laravel-vite-plugin';
import { resolve } from 'node:path';
import path from 'path';
import tailwindcss from 'tailwindcss';
import { defineConfig } from 'vite';
import { VitePWA } from 'vite-plugin-pwa';
import { IMAGE_CACHE } from './resources/js/lib/imageCache';

export default defineConfig({
    plugins: [
        laravel({
            input: ['resources/js/app.ts'],
            ssr: 'resources/js/ssr.ts',
            refresh: true,
        }),
        vue({
            template: {
                transformAssetUrls: {
                    base: null,
                    includeAbsolute: false,
                },
            },
        }),
        VitePWA({
            registerType: 'autoUpdate',
            workbox: {
                // Precache only the small shell. Precaching every `.js` chunk made each new visitor (and
                // every deploy) pull the whole ~5MB build in the background — jspdf, TipTap, every admin
                // page — and with `navigateFallback: null` there is no offline page to benefit from it.
                // Route chunks are cached on first use instead (see `build-js` below).
                globPatterns: ['**/*.{css,ico,png,svg,woff,woff2}'],
                navigateFallback: null,
                runtimeCaching: [
                    {
                        // Content-hashed, so CacheFirst is always safe; stale hashes age out.
                        urlPattern: /\/build\/assets\/.*\.js$/i,
                        handler: 'CacheFirst',
                        options: {
                            cacheName: 'build-js',
                            expiration: { maxEntries: 150, maxAgeSeconds: 60 * 60 * 24 * 30 },
                        },
                    },
                    {
                        urlPattern: /^https:\/\/fonts\.bunny\.net\/.*/i,
                        handler: 'CacheFirst',
                        options: {
                            cacheName: 'bunny-fonts',
                            expiration: { maxEntries: 10, maxAgeSeconds: 60 * 60 * 24 * 365 },
                        },
                    },
                    {
                        // Card images. Generated cards are asked for as `…png?v=<date>` (see cacheBustedImagePath), so the query string is allowed:
                        // the old pattern ended at the extension and never cached those, which are most of the cards. The version in the URL is the
                        // cache key, so a regenerated card is fetched fresh. About 90 KB a card (JPEG): 3500 is the whole catalogue with room over (see docs/performance.md); a browser that runs short of space drops the oldest first (purgeOnQuotaError).
                        urlPattern: /\/storage\/[^?#]*\.(png|jpe?g|webp|svg)(\?.*)?$/i,
                        handler: 'CacheFirst',
                        options: {
                            cacheName: IMAGE_CACHE,
                            cacheableResponse: { statuses: [200] },
                            // The server may answer the same URL with a WebP or a JPEG depending on the Accept header (`Vary: Accept`). A saved copy
                            // answers every request for that URL, whoever saved it: the page's <img> and the Save for offline fetch ask differently.
                            matchOptions: { ignoreVary: true },
                            expiration: { maxEntries: 3500, maxAgeSeconds: 60 * 60 * 24 * 90, purgeOnQuotaError: true },
                        },
                    },
                ],
            },
            manifest: {
                name: 'BiggerHat',
                short_name: 'BiggerHat',
                description: 'Malifaux miniatures database, crew builder, game tracker, and tournament manager',
                theme_color: '#171717',
                background_color: '#0a0a0a',
                display: 'standalone',
                start_url: '/',
                scope: '/',
                icons: [
                    { src: '/android-chrome-192x192.png', sizes: '192x192', type: 'image/png' },
                    { src: '/android-chrome-512x512.png', sizes: '512x512', type: 'image/png' },
                    { src: '/android-chrome-512x512.png', sizes: '512x512', type: 'image/png', purpose: 'maskable' },
                ],
            },
        }),
    ],
    resolve: {
        alias: {
            '@': path.resolve(__dirname, './resources/js'),
            'ziggy-js': resolve(__dirname, 'vendor/tightenco/ziggy'),
        },
    },
    css: {
        postcss: {
            plugins: [tailwindcss, autoprefixer],
        },
    },
    build: {
        sourcemap: false,
        // Target evergreen browsers (Edge 88+ / Chrome 87+ / Firefox 78+ /
        // Safari 14+) so esbuild emits less downleveled code — smaller
        // bundles for users.
        target: 'es2022',
        rollupOptions: {
            // Vendor splitting for runtime cache hit rate — frequent app
            // changes don't bust the heavy TipTap/ProseMirror/UI chunks.
            output: {
                manualChunks: (id) => {
                    if (id.includes('node_modules')) {
                        if (id.includes('@tiptap')) return 'vendor-tiptap';
                        if (id.includes('prosemirror')) return 'vendor-prosemirror';
                        if (id.includes('@tanstack')) return 'vendor-tanstack';
                        if (id.includes('radix-vue') || id.includes('reka-ui') || id.includes('vaul-vue')) return 'vendor-ui';
                        if (id.includes('lucide')) return 'vendor-icons';
                        if (id.includes('@inertiajs')) return 'vendor-inertia';
                        if (id.includes('@vueuse')) return 'vendor-vueuse';
                        if (id.includes('vue')) return 'vendor-vue';
                    }
                },
            },
        },
    },
});
