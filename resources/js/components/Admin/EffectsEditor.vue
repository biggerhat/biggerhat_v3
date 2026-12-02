<script setup lang="ts">
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { Switch } from '@/components/ui/switch';
import { usePage } from '@inertiajs/vue3';
import { Plus, Trash2 } from 'lucide-vue-next';
import { computed } from 'vue';

/**
 * Edits the `effects` list of an ability, action or trigger: what the tabletop acts on, next to the card text (which stays the rule). The
 * shapes and allowed values come from App\Support\Tabletop\Effects (passed as `options`); the server validates and cleans what is sent.
 */
interface Effect {
    type: string;
    delta?: number | null;
    applies_to?: string | null;
    stacks?: boolean;
    scope?: string | null;
    traits?: string[];
    during?: string | null;
    passes?: string[];
    radius?: number | null;
    friendly_immune?: boolean;
}
interface Option {
    value: string;
    label: string;
}
interface Options {
    types: Option[];
    applies_to: Option[];
    scopes: Option[];
    during: Option[];
    passes: Option[];
    traits: string[];
    max: number;
}

const props = defineProps<{ options: Options }>();
const effects = defineModel<Effect[]>({ default: () => [] });

const blank = (type: string): Effect =>
    type === 'hand_size'
        ? { type, delta: 1, applies_to: 'self', stacks: false }
        : type === 'ignores_terrain'
          ? { type, traits: [], scope: 'always' }
          : type === 'speed'
            ? { type, delta: 2, scope: 'action', during: 'both' }
            : type === 'ignores_movement'
              ? { type, passes: [], scope: 'action' }
              : { type, radius: 2, traits: [], friendly_immune: false };

const add = () => effects.value.push(blank(props.options.types[0].value));
const remove = (i: number) => effects.value.splice(i, 1);
const retype = (i: number, type: string) => (effects.value[i] = blank(type));
const toggleTrait = (e: Effect, trait: string) => {
    const set = new Set(e.traits ?? []);
    if (set.has(trait)) set.delete(trait);
    else set.add(trait);
    e.traits = props.options.traits.filter((t) => set.has(t));
};

const togglePass = (e: Effect, pass: string) => {
    const set = new Set(e.passes ?? []);
    if (set.has(pass)) set.delete(pass);
    else set.add(pass);
    e.passes = props.options.passes.map((p) => p.value).filter((p) => set.has(p));
};

const errors = computed(() => {
    const all = usePage().props.errors as Record<string, string>;

    return Object.entries(all)
        .filter(([key]) => key === 'effects' || key.startsWith('effects.'))
        .map(([, message]) => message);
});
</script>

<template>
    <div class="space-y-3" data-testid="effects-editor">
        <p class="text-sm text-muted-foreground">
            What the tabletop acts on when a model with this is on the table. The text above is still the rule: add an effect only where the text does
            one of these things.
        </p>
        <div v-for="(e, i) in effects" :key="i" class="space-y-3 rounded-md border p-3" data-testid="effect-row">
            <div class="flex items-end gap-2">
                <div class="min-w-0 flex-1 space-y-1.5">
                    <Label :for="`effect-type-${i}`">Effect</Label>
                    <Select :model-value="e.type" @update:model-value="(v) => retype(i, String(v))">
                        <SelectTrigger :id="`effect-type-${i}`"><SelectValue /></SelectTrigger>
                        <SelectContent>
                            <SelectItem v-for="t in options.types" :key="t.value" :value="t.value">{{ t.label }}</SelectItem>
                        </SelectContent>
                    </Select>
                </div>
                <Button type="button" variant="ghost" size="sm" :aria-label="`Remove effect ${i + 1}`" @click="remove(i)"
                    ><Trash2 class="size-4"
                /></Button>
            </div>

            <template v-if="e.type === 'hand_size'">
                <div class="grid gap-3 md:grid-cols-3">
                    <div class="space-y-1.5">
                        <Label :for="`effect-delta-${i}`">Change to the maximum hand size</Label>
                        <Input :id="`effect-delta-${i}`" v-model.number="e.delta" type="number" min="-3" max="3" step="1" />
                    </div>
                    <div class="space-y-1.5">
                        <Label :for="`effect-applies-${i}`">Affects</Label>
                        <Select v-model="e.applies_to">
                            <SelectTrigger :id="`effect-applies-${i}`"><SelectValue /></SelectTrigger>
                            <SelectContent>
                                <SelectItem v-for="a in options.applies_to" :key="a.value" :value="a.value">{{ a.label }}</SelectItem>
                            </SelectContent>
                        </Select>
                    </div>
                    <div class="flex items-center gap-2 pt-6">
                        <Switch :id="`effect-stacks-${i}`" v-model="e.stacks" />
                        <Label :for="`effect-stacks-${i}`">Stacks with other copies</Label>
                    </div>
                </div>
                <p class="text-xs text-muted-foreground">Left off, only the strongest of several such effects counts.</p>
            </template>

            <template v-else-if="e.type === 'speed' || e.type === 'ignores_movement'">
                <div class="grid gap-3 md:grid-cols-3">
                    <div v-if="e.type === 'speed'" class="space-y-1.5">
                        <Label :for="`effect-speed-${i}`">Change to Sp</Label>
                        <Input :id="`effect-speed-${i}`" v-model.number="e.delta" type="number" min="-4" max="4" step="1" />
                    </div>
                    <div v-if="e.type === 'speed'" class="space-y-1.5">
                        <Label :for="`effect-during-${i}`">For</Label>
                        <Select v-model="e.during">
                            <SelectTrigger :id="`effect-during-${i}`"><SelectValue /></SelectTrigger>
                            <SelectContent>
                                <SelectItem v-for="d in options.during" :key="d.value" :value="d.value">{{ d.label }}</SelectItem>
                            </SelectContent>
                        </Select>
                    </div>
                    <div class="space-y-1.5">
                        <Label :for="`effect-scope-${i}`">When</Label>
                        <Select v-model="e.scope">
                            <SelectTrigger :id="`effect-scope-${i}`"><SelectValue /></SelectTrigger>
                            <SelectContent>
                                <SelectItem v-for="s in options.scopes" :key="s.value" :value="s.value">{{ s.label }}</SelectItem>
                            </SelectContent>
                        </Select>
                    </div>
                </div>
                <fieldset v-if="e.type === 'ignores_movement'" class="space-y-1.5">
                    <legend class="text-sm font-medium">The move passes</legend>
                    <div class="flex flex-wrap gap-2">
                        <Button
                            v-for="p in options.passes"
                            :key="p.value"
                            type="button"
                            size="sm"
                            :variant="e.passes?.includes(p.value) ? 'default' : 'outline'"
                            :aria-pressed="!!e.passes?.includes(p.value)"
                            @click="togglePass(e, p.value)"
                            >{{ p.label }}</Button
                        >
                    </div>
                    <p class="text-xs text-muted-foreground">
                        The tabletop shows this as a reminder on the move; it does not measure models or height.
                    </p>
                </fieldset>
                <p v-else class="text-xs text-muted-foreground">Several Sp effects add together. "Always" is applied without asking.</p>
            </template>

            <template v-else>
                <div v-if="e.type === 'ignores_terrain'" class="space-y-1.5">
                    <Label :for="`effect-scope-${i}`">When</Label>
                    <Select v-model="e.scope">
                        <SelectTrigger :id="`effect-scope-${i}`" class="md:w-72"><SelectValue /></SelectTrigger>
                        <SelectContent>
                            <SelectItem v-for="s in options.scopes" :key="s.value" :value="s.value">{{ s.label }}</SelectItem>
                        </SelectContent>
                    </Select>
                </div>
                <div v-else class="grid gap-3 md:grid-cols-2">
                    <div class="space-y-1.5">
                        <Label :for="`effect-radius-${i}`">Radius around the model (inches)</Label>
                        <Input :id="`effect-radius-${i}`" v-model.number="e.radius" type="number" min="0.5" max="12" step="0.5" />
                    </div>
                    <div class="flex items-center gap-2 pt-6">
                        <Switch :id="`effect-immune-${i}`" v-model="e.friendly_immune" />
                        <Label :for="`effect-immune-${i}`">Friendly models are unaffected</Label>
                    </div>
                </div>
                <fieldset class="space-y-1.5">
                    <legend class="text-sm font-medium">
                        {{ e.type === 'ignores_terrain' ? 'Terrain it ignores' : 'The area is terrain that is' }}
                    </legend>
                    <div class="flex flex-wrap gap-2">
                        <Button
                            v-for="t in options.traits"
                            :key="t"
                            type="button"
                            size="sm"
                            :variant="e.traits?.includes(t) ? 'default' : 'outline'"
                            :aria-pressed="!!e.traits?.includes(t)"
                            class="capitalize"
                            @click="toggleTrait(e, t)"
                            >{{ t }}</Button
                        >
                    </div>
                </fieldset>
            </template>
        </div>
        <Button v-if="effects.length < options.max" type="button" variant="outline" size="sm" data-testid="effect-add" @click="add"
            ><Plus class="mr-1.5 size-4" /> Add an effect</Button
        >
        <InputError v-for="(message, n) in errors" :key="n" :message="message" />
    </div>
</template>
