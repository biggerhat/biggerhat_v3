import '../css/app.css';

import { gatewayRetry } from '@/lib/gatewayRetry';
import { pageTitle, resolvePage } from '@/lib/resolvePage';
import { createInertiaApp, Head, Link, router } from '@inertiajs/vue3';
import { createApp, h } from 'vue';

import { ZiggyVue } from 'ziggy-js';
import { initializeAccent, initializeTextSize, initializeTheme } from './composables/useAppearance';

// Extend ImportMeta interface for Vite...
declare module 'vite/client' {
    interface ImportMetaEnv {
        readonly VITE_APP_NAME: string;
        [key: string]: string | boolean | undefined;
    }

    interface ImportMeta {
        readonly env: ImportMetaEnv;
        readonly glob: <T>(pattern: string) => Record<string, () => Promise<T>>;
    }
}

createInertiaApp({
    title: pageTitle,
    resolve: resolvePage,
    setup({ el, App, props, plugin }) {
        createApp({ render: () => h(App, props) })
            .use(plugin)
            .use(ZiggyVue)
            .component('Link', Link)
            .component('Head', Head)
            .mount(el);
        // Tells the start-up watchdog in app.blade.php that the app got going.
        window.__appMounted = true;
    },
    progress: {
        color: '#4B5563',
    },
});

// This will set light / dark mode on page load...
initializeTheme();
// Apply the saved per-faction accent (no-op if user hasn't picked one).
initializeAccent();
// Re-apply the saved reader text size.
initializeTextSize();

// After every Inertia navigation, sync <meta name="csrf-token"> with the
// shared `csrf_token` prop. Without this, the meta tag stays at whatever
// was rendered on the FIRST page load, so a user who logs in mid-session
// (e.g. via a join link → login → game tracker chain) keeps sending the
// pre-login token from raw fetch() calls and gets 419'd until they
// hard-refresh. Inertia events run on every visit, including same-page
// reloads, keeping the tag aligned with the live session.
router.on('success', (event) => {
    const props = event.detail?.page?.props as { csrf_token?: string } | undefined;
    const token = props?.csrf_token;
    if (!token || typeof document === 'undefined') return;
    const meta = document.querySelector<HTMLMetaElement>('meta[name="csrf-token"]');
    if (meta && meta.content !== token) {
        meta.content = token;
    }
});

// A 502/503/504 while the server restarts (a deploy) is shown by Inertia as a full-page error modal and leaves the page empty. Repeat the
// read a few times, quietly, and only show the error if the server stays down. Retries are counted per URL and reset once one succeeds.
const gatewayAttempts = new Map<string, number>();
router.on('invalid', (event) => {
    const response = event.detail.response as Parameters<typeof gatewayRetry>[0];
    const key = response.config?.url ?? '';
    const retry = gatewayRetry(response, gatewayAttempts.get(key) ?? 0);
    if (!retry) {
        gatewayAttempts.delete(key);
        return;
    }
    gatewayAttempts.set(key, (gatewayAttempts.get(key) ?? 0) + 1);
    setTimeout(() => router.visit(retry.url, { method: 'get', preserveState: true, preserveScroll: true, only: retry.only }), retry.delay);
    return false;
});
router.on('success', () => gatewayAttempts.clear());

// Send a GA4 page_view on each Inertia (SPA) navigation. The initial load is
// already counted by gtag('config') in the Blade head; without this, every
// subsequent <Link> visit (client-side pushState, no full reload) is invisible
// to GA — the main cause of pageview undercounting. Consent Mode decides whether
// the hit uses cookies, so we always send: GA downgrades to a cookieless ping
// when analytics_storage is denied. Dedupe by URL so back/forward and same-page
// reloads don't double-count, and so the first navigate back to the landing URL
// isn't counted twice with the Blade config hit.
let lastTrackedUrl = typeof window !== 'undefined' ? window.location.pathname + window.location.search : null;
router.on('navigate', (event) => {
    if (typeof window === 'undefined' || typeof window.gtag !== 'function') return;
    const url = event.detail?.page?.url;
    if (!url || url === lastTrackedUrl) return;
    lastTrackedUrl = url;
    window.gtag('event', 'page_view', {
        page_location: window.location.href,
        page_title: document.title,
        page_path: url,
    });
});

// Register PWA service worker
if ('serviceWorker' in navigator) {
    window.addEventListener('load', () => {
        navigator.serviceWorker.register('/build/sw.js').catch(() => {
            // SW registration failed — app works fine without it
        });
        // the card image cache used to be called `storage-images`; nothing reads it now, so give the space back
        void window.caches?.delete('storage-images');
    });
}
