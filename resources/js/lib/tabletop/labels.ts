/**
 * What is written on a model's base. A model's name without its title ("Rusty Alyce, Trigger Happy" is "Rusty Alyce"); the first letter of
 * each word, leaving out "the", "and" and "of" ("The Damned" is D, "Austera and Twigge" is AT, "Grave Goo" is GG); a one-word name gives its
 * first two letters ("Kurgan" is Ku), because one letter alone is hard to place. Where bases would read the same, a number tells them apart:
 * two of the same model are GG1 and GG2.
 */
const SKIPPED = new Set(['the', 'and', 'of', 'a', 'an', '&']);

/** A model's name without the title after its comma. */
export const shortName = (name: string): string => {
    const first = name.split(',')[0].trim();
    return first || name.trim();
};

/** The letters for one name, before any clash is settled. */
export function baseLabel(name: string): string {
    const all = shortName(name)
        .replace(/\([^)]*\)/g, ' ') // "(Sculpt 2)" is not part of the name
        .split(/[\s\-/]+/)
        .filter(Boolean);
    const words = all.filter((w) => !SKIPPED.has(w.toLowerCase()));
    const use = words.length ? words : all;
    if (!use.length) return '?';
    if (use.length === 1) return use[0].slice(0, 2);
    return use
        .slice(0, 3)
        .map((w) => w.charAt(0).toUpperCase())
        .join('');
}

/** The label of every model, by id: its letters, numbered where more than one base would otherwise read the same. */
export function modelLabels(models: { id: string; name: string }[]): Map<string, string> {
    const byLabel = new Map<string, { id: string; name: string }[]>();
    for (const m of models) {
        const label = baseLabel(m.name);
        byLabel.set(label, [...(byLabel.get(label) ?? []), m]);
    }
    const out = new Map<string, string>();
    for (const [label, group] of byLabel) {
        if (group.length === 1) out.set(group[0].id, label);
        else group.forEach((m, i) => out.set(m.id, `${label}${i + 1}`));
    }
    return out;
}
