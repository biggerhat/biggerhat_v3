/** Release status helpers (Beta / Spoiler / Released). A card is as unreleased as the least released thing on it. */
export type ReleaseStatus = 'released' | 'spoiler' | 'beta';

const rank: Record<string, number> = { beta: 0, spoiler: 1, released: 2 };

/** The least released of the given statuses; missing ones count as released. */
export function leastReleased(...statuses: (string | null | undefined)[]): ReleaseStatus {
    let least: ReleaseStatus = 'released';
    for (const status of statuses) {
        if (status && status in rank && rank[status] < rank[least]) least = status as ReleaseStatus;
    }
    return least;
}
