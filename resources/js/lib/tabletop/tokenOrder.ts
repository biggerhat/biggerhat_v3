/**
 * The order tokens are offered in on the table: the ones the game's crews use first, then the everyday ones every model can have, then
 * everything else alphabetically. Used by the right-click menu, so the few tokens you reach for are not buried under "Abandoned, Adaptable...".
 */
export const BASIC_TOKEN_NAMES = [
    'Burning',
    'Distracted',
    'Fast',
    'Focus',
    'Injured',
    'Poison',
    'Shielded',
    'Slow',
    'Staggered',
    'Stunned',
    'Summon',
];

export function orderTokens<T extends { id: number; name: string }>(tokens: T[], crewTokenIds: Iterable<number> = []): T[] {
    const crew = new Set(crewTokenIds);
    const basic = new Map(BASIC_TOKEN_NAMES.map((n, i) => [n.toLowerCase(), i]));
    const rank = (t: T) => (crew.has(t.id) ? 0 : basic.has(t.name.toLowerCase()) ? 1 : 2);
    return [...tokens].sort((a, b) => rank(a) - rank(b) || a.name.localeCompare(b.name));
}
