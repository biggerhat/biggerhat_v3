<script setup lang="ts">
import type { SideScoring } from '@/components/Tabletop/BoardTurnDialog.vue';
import type { TurnState } from '@/components/Game/GameTurnBar.vue';
import { Button } from '@/components/ui/button';
import { Check } from 'lucide-vue-next';
import { computed } from 'vue';

/**
 * Where a turn is, as four steps along the top of the table: start phase (discard and draw), initiative, activations, and the end of the
 * turn (score, choose the next scheme). It shows the state the server keeps and offers the one thing to do next; the rules stay with the
 * turn bar (initiative, passing) and the End my turn window.
 */
const props = defineProps<{
    turn: TurnState;
    /** The slots this viewer plays. */
    mine: number[];
    names: Record<number, string>;
    /** What ending the turn needs, by slot (a side that has scored is done). */
    scoring?: Record<number, SideScoring>;
}>();
const emit = defineEmits<{ startPhase: []; endTurn: [slot: number] }>();

const nameOf = (slot: number | null) => (slot === null ? 'Nobody' : (props.names[slot] ?? `Player ${slot}`));
const iChoose = computed(() => props.turn.chooser !== null && props.mine.includes(props.turn.chooser));
const slots = computed(() => Object.keys(props.turn.unactivated).map(Number));
/** Every model on both sides has activated (or passed). */
const allActivated = computed(
    () => props.turn.initiative !== null && slots.value.length > 0 && slots.value.every((s) => props.turn.unactivated[s] === 0),
);
/** The sides I play that have not scored the turn yet. */
const toScore = computed(() => props.mine.filter((s) => props.scoring?.[s] && !props.scoring[s].turn_complete));
const allScored = computed(() => props.mine.length > 0 && props.mine.every((s) => props.scoring?.[s]?.turn_complete));

type Step = { key: string; label: string; done: boolean };
const steps = computed<Step[]>(() => [
    { key: 'start', label: 'Start phase', done: props.turn.initiative !== null },
    { key: 'initiative', label: 'Initiative', done: props.turn.initiative !== null },
    { key: 'activate', label: 'Activations', done: allActivated.value },
    { key: 'end', label: 'End of turn', done: allScored.value },
]);
/** The first step that is not done. */
const current = computed(() => steps.value.find((s) => !s.done)?.key ?? 'end');
const hint = computed(() => {
    switch (current.value) {
        case 'start':
        case 'initiative':
            return iChoose.value
                ? 'Choose who has initiative below. Your Fate hand: discard what you do not want and draw up to your limit.'
                : `${nameOf(props.turn.chooser)} chooses initiative. You can discard and draw your Fate hand meanwhile.`;
        case 'activate':
            return props.turn.active !== null ? `${nameOf(props.turn.active)} to activate.` : 'Activate your models.';
        default:
            return allScored.value
                ? 'You have scored this turn. The next turn begins when the other player has too.'
                : 'Everything has activated: score the turn and choose your next scheme.';
    }
});
</script>

<template>
    <div class="space-y-1.5 rounded-md border bg-muted/20 px-3 py-2 text-sm" data-testid="turn-stepper">
        <ol class="flex flex-wrap items-center gap-x-3 gap-y-1" aria-label="Where the turn is">
            <li
                v-for="(s, i) in steps"
                :key="s.key"
                class="flex items-center gap-1"
                :class="s.key === current ? 'font-semibold text-primary' : s.done ? 'text-muted-foreground' : 'text-muted-foreground/70'"
                :aria-current="s.key === current ? 'step' : undefined"
                :data-testid="`turn-step-${s.key}`"
            >
                <Check v-if="s.done" class="size-3.5 text-green-600 dark:text-green-400" />
                <span v-else class="flex size-4 items-center justify-center rounded-full border text-2xs" aria-hidden="true">{{ i + 1 }}</span>
                {{ s.label }}
            </li>
        </ol>
        <div class="flex flex-wrap items-center gap-2">
            <span class="text-xs text-muted-foreground" data-testid="turn-stepper-hint">{{ hint }}</span>
            <Button
                v-if="current === 'start' || current === 'initiative'"
                size="sm"
                variant="outline"
                data-testid="turn-stepper-start"
                @click="emit('startPhase')"
                >Start phase</Button
            >
            <Button v-if="allActivated && toScore.length" size="sm" data-testid="turn-stepper-end" @click="emit('endTurn', toScore[0])"
                >End my turn</Button
            >
        </div>
    </div>
</template>
