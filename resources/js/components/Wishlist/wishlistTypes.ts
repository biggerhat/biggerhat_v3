export type WishlistKind = 'character' | 'miniature' | 'package' | 'unit' | 'unit_sculpt';

export interface WishlistItem {
    item_id: number;
    type: WishlistKind;
    id: number;
    name: string;
    subtitle: string | null;
    image: string | null;
    href: string | null;
    faction: string | null;
    allegiance: string | null;
    factions: Array<{ value: string; label: string; logo: string }>;
    notes: string | null;
    priority: number;
    owned: boolean;
    added_at: string | null;
}

export const KIND_LABEL: Record<WishlistKind, string> = {
    character: 'Character',
    miniature: 'Miniature',
    package: 'Package',
    unit: 'TOS Unit',
    unit_sculpt: 'TOS Sculpt',
};

export const KIND_PLURAL: Record<WishlistKind, string> = {
    character: 'Characters',
    miniature: 'Miniatures',
    package: 'Packages',
    unit: 'Units',
    unit_sculpt: 'Sculpts',
};

export const KIND_BADGE: Record<WishlistKind, string> = {
    character: 'bg-blue-100 text-blue-800 dark:bg-blue-900 dark:text-blue-200',
    package: 'bg-amber-100 text-amber-800 dark:bg-amber-900 dark:text-amber-200',
    miniature: 'bg-purple-100 text-purple-800 dark:bg-purple-900 dark:text-purple-200',
    unit: 'bg-emerald-100 text-emerald-800 dark:bg-emerald-900 dark:text-emerald-200',
    unit_sculpt: 'bg-teal-100 text-teal-800 dark:bg-teal-900 dark:text-teal-200',
};

export const PRIORITIES = [
    { value: 3, label: 'High' },
    { value: 2, label: 'Medium' },
    { value: 1, label: 'Low' },
    { value: 0, label: 'None' },
] as const;

export const priorityLabel = (p: number): string | null => PRIORITIES.find((x) => x.value === p && x.value > 0)?.label ?? null;
