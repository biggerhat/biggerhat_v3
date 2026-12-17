/**
 * Fetch card images ahead of need, so a crew or a game that was open on a good connection still shows its cards with none. The service
 * worker's `storage-images` rule (vite.config.ts) keeps whatever is fetched from /storage/, so this only has to ask for the files: it does
 * not touch the Cache API itself. Quiet by design: it waits for the browser to be idle, does a few at a time, skips what it has already
 * asked for this visit, and does nothing on Data Saver, offline, or without a service worker.
 */
import { IMAGE_CACHE } from './imageCache.ts';

const asked = new Set<string>();
const CONCURRENCY = 3;
/** What an <img> asks for, so the server gives these the same (smaller, WebP) file when the browser takes it. */
const IMAGE_ACCEPT = { Accept: 'image/avif,image/webp,image/apng,image/svg+xml,image/*,*/*;q=0.8' };

/** The URL of an image path as the cards ask for it (`/storage/…`), or null for nothing. */
export const storageUrl = (path: string | null | undefined): string | null => (path ? `/storage/${path.replace(/^\/+/, '')}` : null);

/** The same list as full URLs, each once. */
export const uniqueImageUrls = (paths: (string | null | undefined)[]): string[] => [
    ...new Set(paths.map(storageUrl).filter((u): u is string => !!u)),
];

export interface SaveResult {
    total: number;
    saved: number;
    failed: number;
}

/**
 * Save images now, on request ("Save for offline"), and say how many really are on the device afterwards. Each is fetched through the
 * service worker, which stores it; then the cache is asked, so the count is what is kept, not what was tried. Rejects when there is no
 * service worker to keep them.
 */
export async function saveImagesForOffline(
    paths: (string | null | undefined)[],
    onProgress?: (done: number, total: number) => void,
): Promise<SaveResult> {
    if (typeof window === 'undefined' || !('serviceWorker' in navigator) || !('caches' in window)) throw new Error('unsupported');
    await navigator.serviceWorker.ready;
    const urls = uniqueImageUrls(paths);
    let done = 0;
    const queue = [...urls];
    const next = async (): Promise<void> => {
        const url = queue.shift();
        if (!url) return;
        try {
            await fetch(url, { credentials: 'same-origin', headers: IMAGE_ACCEPT });
        } catch {
            // counted below by what the cache holds
        }
        onProgress?.(++done, urls.length);
        return next();
    };
    await Promise.all(Array.from({ length: CONCURRENCY }, next));
    const cache = await caches.open(IMAGE_CACHE);
    const kept = await Promise.all(urls.map(async (u) => !!(await cache.match(u))));
    const saved = kept.filter(Boolean).length;
    return { total: urls.length, saved, failed: urls.length - saved };
}

export function precacheImages(paths: (string | null | undefined)[]): void {
    if (typeof window === 'undefined' || !('serviceWorker' in navigator) || navigator.onLine === false) return;
    const connection = (navigator as Navigator & { connection?: { saveData?: boolean } }).connection;
    if (connection?.saveData) return;

    const queue = uniqueImageUrls(paths).filter((u) => !asked.has(u));
    queue.forEach((u) => asked.add(u));
    if (!queue.length) return;

    const run = async () => {
        const next = async (): Promise<void> => {
            const url = queue.shift();
            if (!url) return;
            try {
                await fetch(url, { credentials: 'same-origin', headers: IMAGE_ACCEPT });
            } catch {
                asked.delete(url); // offline or failed: ask again another time
            }
            return next();
        };
        await Promise.all(Array.from({ length: CONCURRENCY }, next));
    };
    const idle = (window as Window & { requestIdleCallback?: (cb: () => void) => number }).requestIdleCallback;
    if (idle) idle(() => void run());
    else setTimeout(() => void run(), 1500);
}
