<script setup lang="ts">
import SchemeSetupFields from '@/components/Game/SchemeSetupFields.vue';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { setupNotes, type RequirementModel, type SchemeRequirement } from '@/lib/game/schemeRequirements';
import { computed, ref, watch } from 'vue';

/**
 * The opening scheme (after deployment, before turn 1), chosen on the table: one scheme from the pool, and whatever it asks you to set up.
 * It sends what the play screen's scheme step sends (games.setup.scheme); the game starts when both players have chosen.
 */
export interface Opening {
    pool: { id: number; name: string; prerequisite?: string | null; requirements?: SchemeRequirement[] }[];
    sides: Record<number, { chosen: boolean }>;
}
export interface SchemeChoice {
    slot: number;
    scheme_id: number;
    scheme_notes: ReturnType<typeof setupNotes>;
}

const props = defineProps<{
    open: boolean;
    opening: Opening;
    names: Record<number, string>;
    models: (RequirementModel & { slot: number })[];
    markers: { id: number; name: string }[];
    busy?: boolean;
    /** Other uses of the same window: naming the scheme a solo opponent was playing, at the end of the game. */
    title?: string;
    description?: string;
    submitLabel?: string;
    /** A button that leaves it unsaid (the opponent's scheme can stay hidden). */
    skipLabel?: string;
}>();
const emit = defineEmits<{ 'update:open': [open: boolean]; submit: [choice: SchemeChoice]; skip: [] }>();

const chosenSlot = ref<number | null>(null);
const schemeId = ref<number | null>(null);
const model = ref('');
const marker = ref('');
const terrain = ref('');

/** The sides that have not chosen yet. */
const sides = computed(() =>
    Object.keys(props.opening.sides)
        .map(Number)
        .filter((s) => !props.opening.sides[s].chosen),
);
const scheme = computed(() => props.opening.pool.find((p) => p.id === schemeId.value) ?? null);
const friendly = computed(() => props.models.filter((m) => m.slot === chosenSlot.value));
const enemy = computed(() => props.models.filter((m) => m.slot !== chosenSlot.value));

function reset() {
    schemeId.value = null;
    model.value = '';
    marker.value = '';
    terrain.value = '';
}
watch(
    () => props.open,
    (open) => {
        if (!open) return;
        chosenSlot.value = sides.value[0] ?? null;
        reset();
    },
);
watch(chosenSlot, reset);
watch(schemeId, () => {
    model.value = '';
    marker.value = '';
    terrain.value = '';
});

function submit() {
    if (chosenSlot.value === null || !scheme.value) return;
    emit('submit', {
        slot: chosenSlot.value,
        scheme_id: scheme.value.id,
        scheme_notes: setupNotes(scheme.value.requirements, { model: model.value, marker: marker.value, terrain: terrain.value }),
    });
}
</script>

<template>
    <Dialog :open="open" @update:open="emit('update:open', $event)">
        <DialogContent class="max-w-md">
            <div data-testid="scheme-dialog" class="contents">
                <DialogHeader>
                    <DialogTitle>{{ title ?? 'Choose your scheme' }}</DialogTitle>
                    <DialogDescription>
                        Pick the scheme you start with from the pool. It stays hidden from the other player. The game begins when both players have
                        chosen.
                    </DialogDescription>
                </DialogHeader>

                <p v-if="!sides.length" class="text-sm text-muted-foreground" data-testid="scheme-dialog-none">
                    Your scheme is chosen. Waiting for the other player.
                </p>
                <template v-else>
                    <div v-if="sides.length > 1" class="flex flex-wrap items-center gap-1" role="group" aria-label="Choosing for">
                        <span class="text-xs text-muted-foreground">Choosing for</span>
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
                    <div class="flex flex-wrap gap-1" role="radiogroup" aria-label="Scheme">
                        <Button
                            v-for="p in opening.pool"
                            :key="p.id"
                            size="sm"
                            :variant="schemeId === p.id ? 'default' : 'outline'"
                            role="radio"
                            :aria-checked="schemeId === p.id"
                            data-testid="scheme-choice"
                            @click="schemeId = p.id"
                            >{{ p.name }}</Button
                        >
                    </div>
                    <SchemeSetupFields
                        v-if="scheme?.requirements?.length"
                        v-model:model="model"
                        v-model:marker="marker"
                        v-model:terrain="terrain"
                        :scheme="scheme"
                        :friendly="friendly"
                        :enemy="enemy"
                        :markers="markers"
                    />
                </template>

                <DialogFooter>
                    <Button variant="outline" @click="emit('update:open', false)">Not yet</Button>
                    <Button :disabled="busy || !scheme || !sides.length" data-testid="scheme-dialog-submit" @click="submit"
                        >Lock in this scheme</Button
                    >
                </DialogFooter>
            </div>
        </DialogContent>
    </Dialog>
</template>
