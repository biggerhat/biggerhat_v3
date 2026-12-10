/**
 * The name of the cache the service worker keeps card images in. It is shared by the worker's rule (vite.config.ts) and by "Save for
 * offline", which asks it what it holds.
 *
 * Bump the number to throw away every saved card image on every device at the next visit (the old cache is not read again and is deleted
 * with the old worker). Needed only if an image file is REPLACED IN PLACE, under the same path: uploads get a fresh uuid in the file name and
 * generated cards carry `?v=<generated at>`, so those change their own address and never need this.
 */
export const IMAGE_CACHE = 'storage-images-v1';
