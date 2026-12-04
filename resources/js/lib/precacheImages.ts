/**
 * Fetch card images ahead of need, so a crew or a game that was open on a good connection still shows its cards with none. The service
 * worker's `storage-images` rule (vite.config.ts) keeps whatever is fetched from /storage/, so this only has to ask for the files: it does
 * not touch the Cache API itself. Quiet by design: it waits for the browser to be idle, does a few at a time, skips what it has already
 * asked for this visit, and does nothing on Data Saver, offline, or without a service worker.
 */
const asked = new Set<string>();
const CONCURRENCY = 3;

/** The URL of an image path as the cards ask for it (`/storage/…`), or null for nothing. */
export const storageUrl = (path: string | null | undefined): string | null => (path ? `/storage/${path.replace(/^\/+/, '')}` : null);

export function precacheImages(paths: (string | null | undefined)[]): void {
    if (typeof window === 'undefined' || !('serviceWorker' in navigator) || navigator.onLine === false) return;
    const connection = (navigator as Navigator & { connection?: { saveData?: boolean } }).connection;
    if (connection?.saveData) return;

    const queue = [...new Set(paths.map(storageUrl).filter((u): u is string => !!u))].filter((u) => !asked.has(u));
    queue.forEach((u) => asked.add(u));
    if (!queue.length) return;

    const run = async () => {
        const next = async (): Promise<void> => {
            const url = queue.shift();
            if (!url) return;
            try {
                await fetch(url, { credentials: 'same-origin' });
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
