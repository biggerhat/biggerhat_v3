<script setup lang="ts">
import FateStartDialog from '@/components/Fate/FateStartDialog.vue';
import { HAND_MAX, type FateFeed } from '@/lib/fate/fate';
import { computed, ref, watch } from 'vue';

/**
 * The start phase, asked for when a new turn begins: a window with your hand that says what you want to discard, then draws you up to your
 * hand limit (CRG, Turn sequence). It comes up by itself once for each side the viewer controls (a solo game has two); closing it leaves
 * the hand as it was, and the same window is still under Effects on the Fate mat ("Start phase") for anyone who closes it by mistake.
 */
const props = defineProps<{
    feed: FateFeed & { start?: () => Promise<void> };
    /** The game's turn number: a rise means a new turn has begun. */
    turn: number | null;
    /** Display names by slot. */
    names?: Record<number, string>;
    /** Someone watching has no hand to discard from. */
    readOnly?: boolean;
}>();

/** The sides still to be asked, in order. */
const queue = ref<number[]>([]);
const open = ref(false);
const slot = computed(() => queue.value[0] ?? null);
/** Whose hand it is, when the viewer has more than one side (a solo game). */
const who = computed(() => (slot.value !== null && props.names?.[slot.value] && sides.value > 1 ? props.names[slot.value] : undefined));
const sides = ref(0);
const player = computed(() => props.feed.state.value?.players.find((p) => p.slot === slot.value) ?? null);

watch(
    () => props.turn,
    async (now, before) => {
        if (props.readOnly || now === null || before === null || before === undefined || now <= before) return;
        await props.feed.start?.();
        const state = props.feed.state.value;
        // a game that never used its Fate deck has nothing to discard
        if (!state?.started) return;
        queue.value = state.players.filter((p) => p.hand !== undefined).map((p) => p.slot);
        sides.value = queue.value.length;
        open.value = queue.value.length > 0;
    },
);

/** Open the window by hand (the turn stepper's Start phase button): for each side the viewer controls. */
async function openNow() {
    if (props.readOnly) return;
    await props.feed.start?.();
    const state = props.feed.state.value;
    if (!state) return;
    queue.value = state.players.filter((p) => p.hand !== undefined).map((p) => p.slot);
    sides.value = queue.value.length;
    open.value = queue.value.length > 0;
}
defineExpose({ open: openNow });

function next() {
    queue.value = queue.value.slice(1);
    open.value = queue.value.length > 0;
}
async function apply(discard: number[], shuffle: boolean) {
    const p = player.value;
    if (!p) return;
    const r = await props.feed.act('refill', { slot: p.slot, discard, shuffle, ...(p.hand_max ? { max: p.hand_max } : {}) });
    if (!r.error) next();
}
// closing the window (not applying) leaves the hand alone and moves on to the next side
watch(open, (isOpen) => {
    if (!isOpen && queue.value.length) next();
});
</script>

<template>
    <FateStartDialog
        :key="slot ?? 0"
        v-model:open="open"
        :who="who"
        :hand="player?.hand ?? []"
        :hand-max="player?.hand_max ?? HAND_MAX"
        :busy="feed.busy.value"
        @apply="apply"
    />
</template>
