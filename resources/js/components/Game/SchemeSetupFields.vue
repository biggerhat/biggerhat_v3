<script setup lang="ts">
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import {
    asksForMarker,
    asksForTerrain,
    modelLabel,
    modelOptions,
    modelRequirement,
    type RequirementModel,
    type SchemeRequirement,
} from '@/lib/game/schemeRequirements';
import { computed } from 'vue';

/**
 * What the scheme being taken asks you to set up: a model, a marker, a note about terrain. One component for the play screen and the
 * tabletop's end-of-turn window; the rules about which models fit are in lib/game/schemeRequirements.ts.
 */
const props = defineProps<{
    scheme: { name: string; prerequisite?: string | null; requirements?: SchemeRequirement[] | null };
    /** The models of the viewer's crew and of the other crew. */
    friendly: RequirementModel[];
    enemy: RequirementModel[];
    markers: { id: number; name: string }[];
}>();
const model = defineModel<string>('model', { default: '' });
const marker = defineModel<string>('marker', { default: '' });
const terrain = defineModel<string>('terrain', { default: '' });

const modelReq = computed(() => modelRequirement(props.scheme.requirements));
const options = computed(() => modelOptions(modelReq.value, props.friendly, props.enemy));
</script>

<template>
    <div v-if="scheme.requirements?.length" class="space-y-1.5 rounded border border-primary/20 bg-primary/5 p-2" data-testid="scheme-setup">
        <div class="text-2xs font-medium uppercase text-muted-foreground">{{ scheme.name }} — Setup</div>
        <div v-if="scheme.prerequisite" class="text-2xs italic text-muted-foreground">{{ scheme.prerequisite }}</div>
        <div v-if="modelReq">
            <Label class="text-2xs uppercase text-muted-foreground">{{ modelLabel(modelReq) }}</Label>
            <Select
                v-if="options.length"
                :model-value="model || '__none__'"
                @update:model-value="(v) => (model = v === '__none__' ? '' : (v as string))"
            >
                <SelectTrigger class="mt-0.5 h-8 text-xs">
                    <SelectValue placeholder="Select..." />
                </SelectTrigger>
                <SelectContent>
                    <SelectItem value="__none__">Select...</SelectItem>
                    <SelectItem v-for="m in options" :key="m.id" :value="m.display_name">
                        {{ m.display_name }}<template v-if="m.cost != null"> ({{ m.cost }}ss)</template>
                    </SelectItem>
                </SelectContent>
            </Select>
            <Input v-else v-model="model" type="text" placeholder="Type model name..." class="mt-0.5 h-8 text-xs" />
        </div>
        <div v-if="asksForMarker(scheme.requirements)">
            <Label class="text-2xs uppercase text-muted-foreground">Target Marker</Label>
            <Select :model-value="marker || '__none__'" @update:model-value="(v) => (marker = v === '__none__' ? '' : (v as string))">
                <SelectTrigger class="mt-0.5 h-8 text-xs">
                    <SelectValue placeholder="Select..." />
                </SelectTrigger>
                <SelectContent>
                    <SelectItem value="__none__">Select...</SelectItem>
                    <SelectItem v-for="m in markers" :key="m.id" :value="m.name">{{ m.name }}</SelectItem>
                </SelectContent>
            </Select>
        </div>
        <div v-if="asksForTerrain(scheme.requirements)">
            <Label class="text-2xs uppercase text-muted-foreground">Terrain Note</Label>
            <Input v-model="terrain" type="text" placeholder="e.g. the building on the left..." class="mt-0.5 h-8 text-xs" />
        </div>
    </div>
</template>
