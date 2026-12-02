<script setup lang="ts">
import { Button } from '@/components/ui/button';
import { Minus, Plus, RotateCcw } from 'lucide-vue-next';
import { computed, ref, watch } from 'vue';
import type { Opening } from '@/components/Tabletop/BoardSchemeDialog.vue';
import type { SideScoring } from '@/components/Tabletop/BoardTurnDialog.vue';

export type Ending =
    | { finished: true; status: string; tie: boolean; winner_slot: number | null }
    | { finished: false; can_finish: boolean; mine_done: boolean; theirs_done: boolean };

/** What a game tells the Game tab. Without it (the sandbox) the panel is a set of counters for this device. */
export interface GameTabInfo {
    turn: number | null;
    maxTurns: number | null;
    strategy: string | null;
    sides: { slot: number; label: string; points: number; soulstones: number; scheme: string | null }[];
    /** The pool the schemes are chosen from. */
    schemes: { id: number; name: string }[];
    /** What ending the turn needs, for each side the viewer scores for (a game in progress). */
    scoring?: Record<number, SideScoring>;
    /** The opening scheme step, while the game is at it. */
    opening?: Opening;
    /** How the game stands at its end: over (and who won), or whether anyone has asked to finish early. */
    ending?: Ending;
    /** The scheme the other player last revealed, by slot: scored or abandoned (a scheme they stood on stays hidden). */
    revealed?: Record<number, { scheme: string; action: string; turn: number }>;
}

const props = defineProps<{ info?: GameTabInfo | null; sideNames: { a: string; b: string }; summaryUrl?: string }>();
const emit = defineEmits<{ endTurn: [slot: number]; chooseScheme: []; fix: []; finish: []; takeBackFinish: []; abandon: [] }>();
const ending = computed(() => props.info?.ending ?? null);
const finished = computed(() => (ending.value?.finished ? ending.value : null));
const running = computed(() => (ending.value && !ending.value.finished ? ending.value : null));
const winnerLabel = computed(() => {
    const e = finished.value;
    if (!e) return '';
    if (e.status === 'abandoned') return 'The game was abandoned.';
    if (e.tie) return 'The game ended in a tie.';
    const side = props.info?.sides.find((x) => x.slot === e.winner_slot);
    return side ? `${side.label} won.` : 'The game is over.';
});
/** The opening scheme is still to be chosen by a side the viewer controls. */
const choosing = computed(() => !!props.info?.opening && Object.values(props.info.opening.sides).some((s) => !s.chosen));
/** The sides that can score this turn here (not yet scored; a solo opponent is scored on the play screen). */
const toScore = computed(() =>
    Object.entries(props.info?.scoring ?? {})
        .filter(([, s]) => s.supported && !s.turn_complete)
        .map(([slot]) => Number(slot)),
);
/** A side has a turn score or a scheme that can still be corrected. */
const fixable = computed(() => Object.values(props.info?.scoring ?? {}).some((s) => s.supported && (s.previous_turn || s.change?.length)));
const scored = computed(() => Object.values(props.info?.scoring ?? {}).some((s) => s.supported && s.turn_complete));

const KEY = 'tabletop-counters-v1';
interface Counters {
    turn: number;
    a: { vp: number; stones: number };
    b: { vp: number; stones: number };
}
const fresh = (): Counters => ({ turn: 1, a: { vp: 0, stones: 0 }, b: { vp: 0, stones: 0 } });
function read(): Counters {
    try {
        const saved = JSON.parse(localStorage.getItem(KEY) ?? 'null');
        if (saved && Number.isInteger(saved.turn) && saved.a && saved.b) return { ...fresh(), ...saved };
    } catch {
        // private window or blocked storage: start from zero
    }
    return fresh();
}
const counters = ref<Counters>(read());
watch(
    counters,
    (c) => {
        try {
            localStorage.setItem(KEY, JSON.stringify(c));
        } catch {
            // the counters still work, they just are not kept
        }
    },
    { deep: true },
);
const step = (side: 'a' | 'b', key: 'vp' | 'stones', by: number) =>
    (counters.value[side][key] = Math.max(0, Math.min(99, counters.value[side][key] + by)));
const stepTurn = (by: number) => (counters.value.turn = Math.max(1, Math.min(9, counters.value.turn + by)));
</script>

<template>
    <div class="space-y-3 text-sm" data-testid="game-panel">
        <!-- a game: what the tracker keeps, read from it -->
        <template v-if="info">
            <div class="flex flex-wrap items-center gap-x-4 gap-y-1">
                <span class="font-medium" data-testid="game-turn"
                    >Turn {{ info.turn ?? '–' }}<span v-if="info.maxTurns" class="text-muted-foreground"> of {{ info.maxTurns }}</span></span
                >
                <span v-if="info.strategy" data-testid="game-strategy"><span class="text-muted-foreground">Strategy</span> {{ info.strategy }}</span>
            </div>
            <div class="grid gap-2 sm:grid-cols-2">
                <div v-for="s in info.sides" :key="s.slot" class="rounded-md border p-2" :data-testid="`game-side-${s.slot}`">
                    <p class="truncate font-medium">{{ s.label }}</p>
                    <p class="text-muted-foreground">
                        <span class="font-medium text-foreground">{{ s.points }}</span> VP ·
                        <span class="font-medium text-foreground">{{ s.soulstones }}</span> soulstones
                    </p>
                    <p v-if="s.scheme" class="mt-1" data-testid="game-scheme">
                        <span class="text-muted-foreground">Your scheme</span> {{ s.scheme }}
                    </p>
                    <p v-if="info.revealed?.[s.slot]" class="mt-1" data-testid="game-revealed">
                        <span class="text-muted-foreground">Last revealed</span> {{ info.revealed[s.slot].scheme }}
                        <span class="text-muted-foreground">({{ info.revealed[s.slot].action }}, turn {{ info.revealed[s.slot].turn }})</span>
                    </p>
                </div>
            </div>
            <div v-if="info.schemes.length" data-testid="game-schemes">
                <p class="mb-1 text-xs font-medium text-muted-foreground">Scheme pool (either player may be playing any of these)</p>
                <ul class="flex flex-wrap gap-1">
                    <li v-for="s in info.schemes" :key="s.id" class="rounded-full border px-2 py-0.5 text-xs">{{ s.name }}</li>
                </ul>
            </div>
            <div v-if="finished" class="space-y-1 rounded-md border border-primary/40 bg-primary/5 p-2" data-testid="game-over">
                <p class="font-semibold">Game over. {{ winnerLabel }}</p>
                <p v-if="finished.status !== 'abandoned'" class="text-muted-foreground">
                    <template v-for="(s, i) in info.sides" :key="s.slot">{{ i ? ' – ' : '' }}{{ s.label }} {{ s.points }} VP</template>
                </p>
                <Button v-if="summaryUrl" size="sm" as-child><a :href="summaryUrl" data-testid="game-summary-link">Open the game summary</a></Button>
            </div>
            <div v-if="running" class="flex flex-wrap items-center gap-2" data-testid="game-finish">
                <template v-if="running.can_finish">
                    <Button v-if="!running.mine_done" size="sm" variant="outline" data-testid="game-finish-open" @click="emit('finish')"
                        >Finish the game</Button
                    >
                    <template v-else>
                        <span class="text-xs text-muted-foreground">You have asked to finish; waiting for the other player.</span>
                        <Button size="sm" variant="ghost" data-testid="game-finish-back" @click="emit('takeBackFinish')">Take it back</Button>
                    </template>
                    <span v-if="running.theirs_done && !running.mine_done" class="text-xs text-muted-foreground"
                        >The other player has asked to finish.</span
                    >
                </template>
                <p v-else-if="info.sides.length && summaryUrl" class="text-xs text-muted-foreground">
                    A solo game is finished on the play screen, which asks for your opponent's last scheme first.
                </p>
                <Button size="sm" variant="ghost" class="text-destructive" data-testid="game-abandon-open" @click="emit('abandon')"
                    >Abandon game</Button
                >
            </div>
            <div v-if="choosing" class="space-y-1" data-testid="choose-scheme">
                <Button size="sm" data-testid="choose-scheme-open" @click="emit('chooseScheme')">Choose your scheme</Button>
            </div>
            <div v-if="fixable" data-testid="fix-open-wrap">
                <Button size="sm" variant="ghost" data-testid="fix-open" @click="emit('fix')">Fix a mistake</Button>
            </div>
            <div v-if="toScore.length || scored" class="space-y-1" data-testid="end-turn">
                <Button v-if="toScore.length" size="sm" data-testid="end-turn-open" @click="emit('endTurn', toScore[0])"
                    >End my turn: score and choose a scheme</Button
                >
                <p v-else class="text-xs text-muted-foreground">You have scored this turn. The next turn begins when the other player has too.</p>
            </div>
            <p class="text-xs text-muted-foreground">
                Points, soulstones and schemes are changed on the play screen; this tab shows them beside the table.
            </p>
        </template>

        <!-- the sandbox: counters for this device -->
        <template v-else>
            <div class="flex items-center gap-2" data-testid="counter-turn">
                <span class="w-14 font-medium">Turn</span>
                <Button size="sm" variant="outline" class="px-2" aria-label="Previous turn" @click="stepTurn(-1)"><Minus class="size-4" /></Button>
                <span class="w-6 text-center text-lg font-semibold" data-testid="counter-turn-value">{{ counters.turn }}</span>
                <Button size="sm" variant="outline" class="px-2" aria-label="Next turn" @click="stepTurn(1)"><Plus class="size-4" /></Button>
                <Button
                    size="sm"
                    variant="ghost"
                    class="ml-auto"
                    title="Back to turn 1 with no points"
                    data-testid="counter-reset"
                    @click="counters = fresh()"
                    ><RotateCcw class="mr-1 size-4" />Reset</Button
                >
            </div>
            <div v-for="side in ['a', 'b'] as const" :key="side" class="rounded-md border p-2" :data-testid="`counter-${side}`">
                <p class="mb-1 font-medium">{{ sideNames[side] }}</p>
                <div class="flex flex-wrap items-center gap-x-4 gap-y-1">
                    <div
                        v-for="row in [
                            { key: 'vp', label: 'VP' },
                            { key: 'stones', label: 'Soulstones' },
                        ] as const"
                        :key="row.key"
                        class="flex items-center gap-1"
                    >
                        <span class="text-muted-foreground">{{ row.label }}</span>
                        <Button
                            size="sm"
                            variant="outline"
                            class="px-2"
                            :aria-label="`Lower ${row.label} for ${sideNames[side]}`"
                            @click="step(side, row.key, -1)"
                            ><Minus class="size-4"
                        /></Button>
                        <span class="w-6 text-center font-semibold" :data-testid="`counter-${side}-${row.key}`">{{ counters[side][row.key] }}</span>
                        <Button
                            size="sm"
                            variant="outline"
                            class="px-2"
                            :aria-label="`Raise ${row.label} for ${sideNames[side]}`"
                            @click="step(side, row.key, 1)"
                            ><Plus class="size-4"
                        /></Button>
                    </div>
                </div>
            </div>
            <p class="text-xs text-muted-foreground">Counters for this table, kept on this device. In a game, the play screen keeps them.</p>
        </template>
    </div>
</template>
