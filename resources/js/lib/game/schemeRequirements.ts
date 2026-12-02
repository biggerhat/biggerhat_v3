/**
 * What the scheme you are about to take asks you to set up: a model (friendly or enemy, perhaps unique or limited by cost), a marker, a
 * note about terrain. The play screen and the tabletop's end-of-turn window both read it from here, so the two cannot drift apart.
 * No imports, so the Node tests can run it directly (`npm run test:tabletop`).
 */

export interface SchemeRequirement {
    type: string;
    unique?: boolean;
    allegiance?: string;
    cost_operator?: string | null;
    cost_value?: number | null;
}

export interface RequirementModel {
    id: number;
    display_name: string;
    station?: string | null;
    cost?: number | null;
}

export interface SetupAnswers {
    model: string;
    marker: string;
    terrain: string;
}

export const modelRequirement = (reqs: SchemeRequirement[] | undefined | null) => reqs?.find((r) => r.type === 'select_model') ?? null;
export const asksForMarker = (reqs: SchemeRequirement[] | undefined | null) => !!reqs?.some((r) => r.type === 'select_marker');
export const asksForTerrain = (reqs: SchemeRequirement[] | undefined | null) => !!reqs?.some((r) => r.type === 'terrain_note');

/** "Unique Enemy Model (Cost >= 7)". */
export function modelLabel(req: SchemeRequirement | null): string {
    if (!req) return '';
    const parts: string[] = [];
    if (req.unique) parts.push('Unique');
    parts.push(req.allegiance === 'friendly' ? 'Friendly' : 'Enemy');
    parts.push('Model');
    if (req.cost_operator && req.cost_value != null) parts.push(`(Cost ${req.cost_operator} ${req.cost_value})`);
    return parts.join(' ');
}

/** The models that fit: from your own crew or the other one, a unique one is not a minion or peon, and the cost test when the cost is known. */
export function modelOptions(req: SchemeRequirement | null, friendly: RequirementModel[], enemy: RequirementModel[]): RequirementModel[] {
    if (!req) return [];
    const pool = req.allegiance === 'friendly' ? friendly : enemy;
    return pool.filter((m) => {
        if (req.unique && (m.station === 'minion' || m.station === 'peon')) return false;
        if (req.cost_operator && req.cost_value != null && m.cost != null && m.cost !== undefined) {
            const cost = m.cost;
            const target = req.cost_value;
            if (req.cost_operator === '>' && !(cost > target)) return false;
            if (req.cost_operator === '<' && !(cost < target)) return false;
            if (req.cost_operator === '>=' && !(cost >= target)) return false;
            if (req.cost_operator === '<=' && !(cost <= target)) return false;
        }
        return true;
    });
}

/** What goes to the server as the next scheme's notes: null when the scheme asks for nothing. */
export function setupNotes(reqs: SchemeRequirement[] | undefined | null, answers: SetupAnswers) {
    if (!reqs?.length) return null;
    return {
        note: null,
        selected_model: answers.model || null,
        selected_marker: answers.marker || null,
        terrain_note: answers.terrain || null,
    };
}
