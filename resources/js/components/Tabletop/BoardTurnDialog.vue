<script setup lang="ts">
import SchemeSetupFields from '@/components/Game/SchemeSetupFields.vue';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { setupNotes, type RequirementModel, type SchemeRequirement } from '@/lib/game/schemeRequirements';
import { computed, ref, watch } from 'vue';

/**
 * End of turn, on the table: what each player scores for the turn and what happens to the scheme they hold (stand on it, abandon it, or
 * score it and take the next one), so nobody has to leave the board for the play screen. It sends the same thing the play screen's Submit
 * Turn does; the rules (a 6 VP scheme limit, the strategy bonus once a game, a scored scheme needing its successor) are kept by the server and
 * mirrored here so the buttons only offer what will be accepted.
 */
export interface SideScoring {
    scheme: { id: number; name: string } | null;
    pool: { id: number; name: string; prerequisite?: string | null; requirements?: SchemeRequirement[] }[];
    scheme_points: number;
    bonus_used: boolean;
    turn_complete: boolean;
    last_turn: boolean;
    supported: boolean;
    /** A solo game's second side: its scheme is hidden, so scoring it means saying which scheme it was playing. */
    opponent?: boolean;
    /** The turn that has just finished, which is the only one whose score can be corrected. */
    previous_turn?: { id: number; turn_number: number; strategy_points: number; scheme_points: number } | null;
    /** The schemes a wrong pick can be changed to. */
    change?: { id: number; name: string }[];
}
export interface TurnSubmission {
    slot: number;
    strategy_points: number;
    strategy_bonus_used: boolean;
    scheme_points: number;
    scheme_action: 'scored' | 'held' | 'discarded';
    next_scheme_id: number | null;
    /** Opponent only: the scheme it was playing, when it scored or discarded it. */
    identified_scheme_id?: number | null;
    next_scheme_notes: ReturnType<typeof setupNotes>;
}

const props = defineProps<{
    open: boolean;
    /** The sides the viewer scores for, by slot. */
    scoring: Record<number, SideScoring>;
    names: Record<number, string>;
    turn: number | null;
    /** Every model on the table, with its side: a scheme can ask for one of yours or one of theirs. */
    models: (RequirementModel & { slot: number })[];
    /** The markers a scheme can ask you to name. */
    markers: { id: number; name: string }[];
    /** The side to open on. */
    startSlot: number | null;
    busy?: boolean;
}>();
const emit = defineEmits<{ 'update:open': [open: boolean]; submit: [turn: TurnSubmission] }>();

const SCHEME_CAP = 6;
const chosenSlot = ref<number | null>(null);
const strategy = ref(0);
const outcome = ref<'scored' | 'held' | 'abandoned'>('held');
const schemePoints = ref(1);
const nextId = ref<number | null>(null);
/** One strategy VP that is the once-a-game bonus rather than the base point. */
const bonusOnly = ref(false);
const setupModel = ref('');
const setupMarker = ref('');
const setupTerrain = ref('');

/** The sides that can be scored here and have not been yet this turn. */
const sides = computed(() =>
    Object.keys(props.scoring)
        .map(Number)
        .filter((s) => props.scoring[s].supported && !props.scoring[s].turn_complete),
);
const side = computed(() => (chosenSlot.value === null ? null : (props.scoring[chosenSlot.value] ?? null)));
const left = computed(() => (side.value ? Math.max(0, SCHEME_CAP - side.value.scheme_points) : 0));
const isOpp = computed(() => !!side.value?.opponent);
const hasScheme = computed(() => isOpp.value || !!side.value?.scheme);
/** The next scheme is taken from the pool; it is the successor of the one that was held. */
const mustPick = computed(() => {
    const s = side.value;
    // the opponent's next scheme is not chosen: it is identified when it is revealed
    if (isOpp.value) return outcome.value !== 'held';
    if (!s || !s.scheme || !s.pool.length) return false;
    if (outcome.value === 'abandoned') return true;
    return outcome.value === 'scored' && !s.last_turn && s.scheme_points + schemePoints.value < SCHEME_CAP;
});
const canPick = computed(() => outcome.value !== 'held' && !!side.value?.pool.length && hasScheme.value);
/** What the pick means: the scheme to take next, or (for a solo opponent) the one it was playing. */
const pickLabel = computed(() => (isOpp.value ? 'Which scheme was it playing' : 'Your next scheme'));
const ready = computed(() => !!side.value && (!mustPick.value || nextId.value !== null));

const nextScheme = computed(() => side.value?.pool.find((p) => p.id === nextId.value) ?? null);
const friendly = computed(() => props.models.filter((m) => m.slot === chosenSlot.value));
const enemy = computed(() => props.models.filter((m) => m.slot !== chosenSlot.value));

function reset() {
    bonusOnly.value = false;
    setupModel.value = '';
    setupMarker.value = '';
    setupTerrain.value = '';
    strategy.value = 0;
    outcome.value = 'held';
    schemePoints.value = 1;
    nextId.value = null;
}
watch(
    () => props.open,
    (open) => {
        if (!open) return;
        chosenSlot.value = props.startSlot !== null && sides.value.includes(props.startSlot) ? props.startSlot : (sides.value[0] ?? null);
        reset();
    },
);
watch(chosenSlot, reset);
watch(outcome, (o) => {
    if (o === 'held') nextId.value = null;
});
watch(nextId, () => {
    setupModel.value = '';
    setupMarker.value = '';
    setupTerrain.value = '';
});
watch(strategy, (v) => {
    if (v !== 1) bonusOnly.value = false;
});

function submit() {
    if (!side.value || chosenSlot.value === null || !ready.value) return;
    const scored = outcome.value === 'scored';
    emit('submit', {
        slot: chosenSlot.value,
        strategy_points: strategy.value,
        strategy_bonus_used: strategy.value === 2 || (strategy.value === 1 && bonusOnly.value),
        scheme_points: scored ? schemePoints.value : 0,
        scheme_action: scored ? 'scored' : outcome.value === 'abandoned' ? 'discarded' : 'held',
        next_scheme_id: outcome.value === 'held' || isOpp.value ? null : nextId.value,
        identified_scheme_id: isOpp.value && outcome.value !== 'held' ? nextId.value : null,
        next_scheme_notes:
            !isOpp.value && outcome.value !== 'held' && nextId.value
                ? setupNotes(nextScheme.value?.requirements, { model: setupModel.value, marker: setupMarker.value, terrain: setupTerrain.value })
                : null,
    });
}
</script>

<template>
    <Dialog :open="open" @update:open="emit('update:open', $event)">
        <DialogContent class="max-w-md">
            <div data-testid="turn-dialog" class="contents">
                <DialogHeader>
                    <DialogTitle>End of turn{{ turn ? ` ${turn}` : '' }}</DialogTitle>
                    <DialogDescription>
                        Say what you scored and what happens to your scheme. When both players have done this, the next turn begins.
                    </DialogDescription>
                </DialogHeader>

                <p v-if="!sides.length" class="text-sm text-muted-foreground" data-testid="turn-dialog-none">
                    Nothing left to score here this turn. A solo opponent is scored on the play screen.
                </p>
                <template v-else>
                    <div v-if="sides.length > 1" class="flex flex-wrap items-center gap-1" role="group" aria-label="Scoring for">
                        <span class="text-xs text-muted-foreground">Scoring for</span>
                        <Button
                            v-for="s in sides"
                            :key="s"
                            size="sm"
                            :variant="s === chosenSlot ? 'default' : 'outline'"
                            :aria-pressed="s === chosenSlot"
                            @click="chosenSlot = s"
                            >{{ names[s] ?? `Player ${s}` }}</Button
                        >
                    </div>
                    <p v-else-if="chosenSlot !== null" class="text-sm font-medium">{{ names[chosenSlot] ?? `Player ${chosenSlot}` }}</p>

                    <section class="space-y-1">
                        <p class="text-sm font-medium">Strategy</p>
                        <div class="flex flex-wrap gap-1" role="radiogroup" aria-label="Strategy VP this turn">
                            <Button
                                v-for="n in [0, 1, 2]"
                                :key="n"
                                size="sm"
                                :variant="strategy === n ? 'default' : 'outline'"
                                :disabled="n === 2 && side?.bonus_used"
                                role="radio"
                                :aria-checked="strategy === n"
                                :data-testid="`turn-strategy-${n}`"
                                @click="strategy = n"
                                >{{ n }} VP{{ n === 2 ? ' (bonus)' : '' }}</Button
                            >
                        </div>
                        <p v-if="side?.bonus_used" class="text-xs text-muted-foreground">The strategy bonus has been used this game.</p>
                        <label v-if="strategy === 1 && !side?.bonus_used" class="flex items-center gap-2 text-xs">
                            <input v-model="bonusOnly" type="checkbox" data-testid="turn-bonus-only" />
                            This point is the once-a-game bonus, not the base point
                        </label>
                    </section>

                    <section class="space-y-1">
                        <p class="text-sm font-medium">
                            Scheme<span v-if="side?.scheme" class="font-normal text-muted-foreground">: {{ side.scheme.name }}</span
                            ><span v-else-if="isOpp" class="font-normal text-muted-foreground">: hidden</span>
                        </p>
                        <p v-if="!hasScheme" class="text-xs text-muted-foreground">No scheme is held.</p>
                        <template v-else>
                            <div class="flex flex-wrap gap-1" role="radiogroup" aria-label="What happens to the scheme">
                                <Button
                                    size="sm"
                                    :variant="outcome === 'scored' ? 'default' : 'outline'"
                                    :disabled="left === 0"
                                    role="radio"
                                    :aria-checked="outcome === 'scored'"
                                    data-testid="turn-scheme-scored"
                                    @click="outcome = 'scored'"
                                    >Scored</Button
                                >
                                <Button
                                    size="sm"
                                    :variant="outcome === 'held' ? 'default' : 'outline'"
                                    role="radio"
                                    :aria-checked="outcome === 'held'"
                                    data-testid="turn-scheme-held"
                                    @click="outcome = 'held'"
                                    >{{ isOpp ? 'Keep it hidden' : 'Stand on it' }}</Button
                                >
                                <Button
                                    size="sm"
                                    :variant="outcome === 'abandoned' ? 'default' : 'outline'"
                                    :disabled="!side?.pool.length"
                                    role="radio"
                                    :aria-checked="outcome === 'abandoned'"
                                    data-testid="turn-scheme-abandoned"
                                    @click="outcome = 'abandoned'"
                                    >{{ isOpp ? 'Discarded it' : 'Abandon it' }}</Button
                                >
                            </div>
                            <div v-if="outcome === 'scored'" class="flex items-center gap-1 text-sm">
                                <span class="text-muted-foreground">Scheme VP</span>
                                <Button
                                    v-for="n in [1, 2].filter((x) => x <= left)"
                                    :key="n"
                                    size="sm"
                                    :variant="schemePoints === n ? 'default' : 'outline'"
                                    :data-testid="`turn-scheme-vp-${n}`"
                                    @click="schemePoints = n"
                                    >{{ n }}</Button
                                >
                                <span class="text-xs text-muted-foreground">({{ left }} of {{ SCHEME_CAP }} left)</span>
                            </div>
                        </template>
                    </section>

                    <section v-if="canPick" class="space-y-1">
                        <p class="text-sm font-medium">
                            {{ pickLabel }}<span v-if="mustPick" class="font-normal text-muted-foreground"> (choose one)</span>
                        </p>
                        <div class="flex flex-wrap gap-1" role="radiogroup" aria-label="Next scheme">
                            <Button
                                v-for="p in side?.pool"
                                :key="p.id"
                                size="sm"
                                :variant="nextId === p.id ? 'default' : 'outline'"
                                role="radio"
                                :aria-checked="nextId === p.id"
                                data-testid="turn-next-scheme"
                                @click="nextId = nextId === p.id ? null : p.id"
                                >{{ p.name }}</Button
                            >
                        </div>
                    </section>
                    <SchemeSetupFields
                        v-if="!isOpp && canPick && nextScheme?.requirements?.length"
                        v-model:model="setupModel"
                        v-model:marker="setupMarker"
                        v-model:terrain="setupTerrain"
                        :scheme="nextScheme"
                        :friendly="friendly"
                        :enemy="enemy"
                        :markers="markers"
                    />
                </template>

                <DialogFooter>
                    <Button variant="outline" @click="emit('update:open', false)">Not yet</Button>
                    <Button :disabled="busy || !ready" data-testid="turn-dialog-submit" @click="submit">Score the turn</Button>
                </DialogFooter>
            </div>
        </DialogContent>
    </Dialog>
</template>
