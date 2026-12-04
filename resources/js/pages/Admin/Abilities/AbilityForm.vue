<script setup lang="ts">
import ReleaseStatusField from '@/components/ReleaseStatusField.vue';
import InputError from '@/components/InputError.vue';
import SearchableMultiselect from '@/components/SearchableMultiselect.vue';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardFooter, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { Switch } from '@/components/ui/switch';
import { Textarea } from '@/components/ui/textarea';
import EffectsEditor from '@/components/Admin/EffectsEditor.vue';
import { Head, router, usePage } from '@inertiajs/vue3';
import { onMounted, type PropType, ref } from 'vue';

const props = defineProps({
    effect_options: {
        type: Object as PropType<any>,
        required: false,
        default() {
            return { types: [], applies_to: [], scopes: [], traits: [], max: 8 };
        },
    },
    ability: {
        type: [Object, Array] as PropType<any>,
        required: false,
        default() {
            return null;
        },
    },
    defensive_ability_types: {
        type: [Object, Array] as PropType<any>,
        required: false,
        default() {
            return [];
        },
    },
    suits: {
        type: [Object, Array] as PropType<any>,
        required: false,
        default() {
            return [];
        },
    },
    characters: {
        type: [Object, Array] as PropType<any>,
        required: false,
        default() {
            return [];
        },
    },
    game_mode_types: {
        type: [Object, Array] as PropType<any>,
        required: false,
        default() {
            return [];
        },
    },
});

const formInfo = ref({
    release_status: 'released',
    effects: [] as any[],
    game_mode_type: 'standard',
    name: null,
    suits: null,
    defensive_ability_type: null,
    costs_stone: false,
    description: null,
    characters: [],
});

const submit = () => {
    router.post(props.ability ? route('admin.abilities.update', props.ability.slug) : route('admin.abilities.store'), formInfo.value);
};

onMounted(() => {
    formInfo.value.game_mode_type = props.ability?.game_mode_type ?? 'standard';
    formInfo.value.name = props.ability?.name ?? null;
    formInfo.value.costs_stone = props.ability?.costs_stone ?? false;
    formInfo.value.defensive_ability_type = props.ability?.defensive_ability_type ?? null;
    formInfo.value.suits = props.ability?.suits ?? null;
    formInfo.value.description = props.ability?.description ?? null;
    formInfo.value.effects = JSON.parse(JSON.stringify(props.ability?.effects ?? []));

    props.ability?.characters.forEach((character) => {
        formInfo.value.characters.push(character.display_name);
    });
});
</script>

<template>
    <Head title="Ability Form" />
    <div class="container mx-auto mt-6">
        <Card>
            <CardHeader>
                <CardTitle as="h1">Ability</CardTitle>
                <CardDescription>Create and Edit Ability Information</CardDescription>
            </CardHeader>
            <CardContent>
                <form>
                    <div class="grid w-full items-center gap-4">
                        <ReleaseStatusField v-model="formInfo.release_status" type="ability" :item="ability" />
                        <div class="flex flex-col space-y-1.5">
                            <Label for="game_mode_type">Game Mode</Label>
                            <Select id="game_mode_type" v-model="formInfo.game_mode_type">
                                <SelectTrigger>
                                    <SelectValue placeholder="Game Mode Type" />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem v-for="mode in props.game_mode_types" :value="mode.value" :key="mode.value">
                                        {{ mode.name }}
                                    </SelectItem>
                                </SelectContent>
                            </Select>
                            <InputError :message="usePage().props.errors.game_mode_type" />
                        </div>
                        <div class="flex flex-col space-y-1.5">
                            <Label for="name">Name</Label>
                            <Input id="name" autofocus v-model="formInfo.name" placeholder="Ability Name" />
                            <InputError :message="usePage().props.errors.name" />
                        </div>
                        <div class="flex flex-col space-y-1.5">
                            <div class="grid auto-rows-min gap-4 md:grid-cols-2">
                                <div class="flex flex-col space-y-1.5">
                                    <Label for="type">Defensive Ability Type</Label>
                                    <Select id="type" v-model="formInfo.defensive_ability_type">
                                        <SelectTrigger>
                                            <SelectValue placeholder="Defensive Ability Type" />
                                        </SelectTrigger>
                                        <SelectContent>
                                            <SelectItem v-for="type in props.defensive_ability_types" :value="type.value" :key="type.value">
                                                {{ type.name }}
                                            </SelectItem>
                                        </SelectContent>
                                    </Select>
                                    <InputError :message="usePage().props.errors.defensive_ability_type" />
                                </div>
                                <div class="flex flex-col space-y-1.5">
                                    <Label for="suits">Required Suits</Label>
                                    <Input id="suits" v-model="formInfo.suits" placeholder="Required Suits" />
                                    <InputError :message="usePage().props.errors.suits" />
                                </div>
                            </div>
                        </div>
                        <div class="flex flex-col space-y-1.5">
                            <div class="grid auto-rows-min gap-4 md:grid-cols-3">
                                <div class="flex flex-col items-center space-y-1.5">
                                    <div class="flex items-center space-x-2">
                                        <Switch id="costs_stone" v-model="formInfo.costs_stone" />
                                        <Label for="costs_stone">Costs A Stone</Label>
                                    </div>
                                    <InputError :message="usePage().props.errors.costs_stone" />
                                </div>
                            </div>
                        </div>
                        <div class="flex flex-col space-y-1.5">
                            <div class="flex flex-col space-y-1.5">
                                <Label for="description">Ability Text</Label>
                                <Textarea id="description" v-model="formInfo.description" placeholder="Type the ability text here." />
                                <InputError :message="usePage().props.errors.description" />
                            </div>
                        </div>
                        <div class="flex flex-col space-y-1.5">
                            <Label>Tabletop effects</Label>
                            <EffectsEditor v-model="formInfo.effects" :options="props.effect_options" />
                        </div>
                        <div class="flex flex-col space-y-1.5">
                            <div class="flex flex-col space-y-1.5">
                                <Label for="characters">Characters</Label>
                                <SearchableMultiselect
                                    v-model="formInfo.characters"
                                    placeholder="Select Characters"
                                    :options="props.characters"
                                    option-value="name"
                                />
                                <InputError :message="usePage().props.errors.characters" />
                            </div>
                        </div>
                    </div>
                </form>
            </CardContent>
            <CardFooter class="flex justify-between px-6 pb-6">
                <Button @click="router.get(route('admin.abilities.index'))" variant="outline"> Cancel </Button>
                <Button @click="submit">Save</Button>
            </CardFooter>
        </Card>
    </div>
</template>
