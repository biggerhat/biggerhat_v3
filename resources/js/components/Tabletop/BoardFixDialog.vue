<script setup lang="ts">
import type { SideScoring } from '@/components/Tabletop/BoardTurnDialog.vue';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { computed, ref, watch } from 'vue';

/**
 * Fixing a mistake from the table: the score of the turn that has just finished (only that turn can be edited), and a scheme that was picked
 * wrongly. The same two corrections the play screen offers, sent to the same endpoints.
 */
export interface EditedTurn {
    slot: number;
    turn_id: number;
    strategy_points: number;
    scheme_points: number;
}
export interface ChangedScheme {
    slot: number;
    scheme_id: number;
}

const props = defineProps<{
    open: boolean;
    scoring: Record<number, SideScoring>;
    names: Record<number, string>;
    busy?: boolean;
}>();
const emit = defineEmits<{ 'update:open': [open: boolean]; editTurn: [turn: EditedTurn]; changeScheme: [change: ChangedScheme] }>();

const chosenSlot = ref<number | null>(null);
const strategy = ref(0);
const scheme = ref(0);
const newScheme = ref<number | null>(null);

/** The sides with something to fix. */
const sides = computed(() =>
    Object.keys(props.scoring)
        .map(Number)
        .filter((s) => props.scoring[s].supported && (props.scoring[s].previous_turn || props.scoring[s].change?.length)),
);
const side = computed(() => (chosenSlot.value === null ? null : (props.scoring[chosenSlot.value] ?? null)));

function load() {
    strategy.value = side.value?.previous_turn?.strategy_points ?? 0;
    scheme.value = side.value?.previous_turn?.scheme_points ?? 0;
    newScheme.value = null;
}
watch(
    () => props.open,
    (open) => {
        if (!open) return;
        chosenSlot.value = sides.value[0] ?? null;
        load();
    },
);
watch(chosenSlot, load);
</script>

<template>
    <Dialog :open="open" @update:open="emit('update:open', $event)">
        <DialogContent class="max-w-md">
            <div data-testid="fix-dialog" class="contents">
                <DialogHeader>
                    <DialogTitle>Fix a mistake</DialogTitle>
                    <DialogDescription>Correct the score of the turn that just finished, or the scheme you went on holding.</DialogDescription>
                </DialogHeader>

                <p v-if="!sides.length" class="text-sm text-muted-foreground" data-testid="fix-dialog-none">Nothing to fix yet.</p>
                <template v-else>
                    <div v-if="sides.length > 1" class="flex flex-wrap items-center gap-1" role="group" aria-label="Fixing for">
                        <span class="text-xs text-muted-foreground">Fixing for</span>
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

                    <section v-if="side?.previous_turn" class="space-y-1.5 rounded-md border p-2" data-testid="fix-turn">
                        <p class="text-sm font-medium">Turn {{ side.previous_turn.turn_number }} score</p>
                        <div class="flex flex-wrap items-center gap-1">
                            <span class="w-20 text-xs text-muted-foreground">Strategy VP</span>
                            <Button
                                v-for="n in [0, 1, 2]"
                                :key="n"
                                size="sm"
                                :variant="strategy === n ? 'default' : 'outline'"
                                :data-testid="`fix-strategy-${n}`"
                                @click="strategy = n"
                                >{{ n }}</Button
                            >
                        </div>
                        <div class="flex flex-wrap items-center gap-1">
                            <span class="w-20 text-xs text-muted-foreground">Scheme VP</span>
                            <Button
                                v-for="n in [0, 1, 2, 3]"
                                :key="n"
                                size="sm"
                                :variant="scheme === n ? 'default' : 'outline'"
                                :data-testid="`fix-scheme-${n}`"
                                @click="scheme = n"
                                >{{ n }}</Button
                            >
                        </div>
                        <Button
                            size="sm"
                            :disabled="busy || (strategy === side.previous_turn.strategy_points && scheme === side.previous_turn.scheme_points)"
                            data-testid="fix-turn-save"
                            @click="
                                emit('editTurn', {
                                    slot: chosenSlot!,
                                    turn_id: side.previous_turn.id,
                                    strategy_points: strategy,
                                    scheme_points: scheme,
                                })
                            "
                            >Save the score</Button
                        >
                    </section>

                    <section v-if="side?.change?.length" class="space-y-1.5 rounded-md border p-2" data-testid="fix-scheme-section">
                        <p class="text-sm font-medium">
                            Your scheme<span v-if="side.scheme" class="font-normal text-muted-foreground">: {{ side.scheme.name }}</span>
                        </p>
                        <div class="flex flex-wrap gap-1" role="radiogroup" aria-label="Change it to">
                            <Button
                                v-for="c in side.change"
                                :key="c.id"
                                size="sm"
                                :variant="newScheme === c.id ? 'default' : 'outline'"
                                role="radio"
                                :aria-checked="newScheme === c.id"
                                data-testid="fix-scheme-choice"
                                @click="newScheme = c.id"
                                >{{ c.name }}</Button
                            >
                        </div>
                        <Button
                            size="sm"
                            :disabled="busy || newScheme === null"
                            data-testid="fix-scheme-save"
                            @click="emit('changeScheme', { slot: chosenSlot!, scheme_id: newScheme! })"
                            >Change my scheme</Button
                        >
                    </section>
                </template>

                <DialogFooter>
                    <Button variant="outline" @click="emit('update:open', false)">Close</Button>
                </DialogFooter>
            </div>
        </DialogContent>
    </Dialog>
</template>
