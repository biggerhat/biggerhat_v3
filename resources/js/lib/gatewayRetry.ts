/**
 * A deploy (or a php-fpm restart) makes nginx answer 502/503/504 for a few seconds. Inertia shows that error page in a modal, and the
 * table behind it is left empty. A page read (a visit or partial reload) is safe to repeat, so we repeat it quietly a few times instead.
 * Writes are never repeated here: a lost reply does not tell us whether the server did the change.
 */
export const GATEWAY_STATUSES = [502, 503, 504];
export const RETRY_DELAYS_MS = [1500, 3000, 6000, 10000];

export interface FailedVisit {
    status?: number;
    config?: { url?: string; method?: string; headers?: Record<string, unknown> | null };
}

export interface Retry {
    url: string;
    only: string[];
    delay: number;
}

/** What to repeat for a failed response, or null when it should not be retried (not a gateway error, not a read, or out of tries). */
export function gatewayRetry(response: FailedVisit, attempt: number): Retry | null {
    if (!response.status || !GATEWAY_STATUSES.includes(response.status)) return null;
    const method = (response.config?.method ?? 'get').toLowerCase();
    const url = response.config?.url;
    if (method !== 'get' || !url || attempt >= RETRY_DELAYS_MS.length) return null;
    const partial = response.config?.headers?.['X-Inertia-Partial-Data'];
    const only = typeof partial === 'string' && partial !== '' ? partial.split(',') : [];
    return { url, only, delay: RETRY_DELAYS_MS[attempt] };
}
