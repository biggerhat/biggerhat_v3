<script setup lang="ts">
import ReleaseStatusField from '@/components/ReleaseStatusField.vue';
import InputError from '@/components/InputError.vue';
import SearchableMultiselect from '@/components/SearchableMultiselect.vue';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardFooter, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { Textarea } from '@/components/ui/textarea';
import { Head, router, usePage } from '@inertiajs/vue3';
import { onMounted, type PropType, ref } from 'vue';

const props = defineProps({
    marker: {
        type: [Object, Array] as PropType<any>,
        required: false,
        default() {
            return null;
        },
    },
    base_sizes: {
        type: [Object, Array] as PropType<any>,
        required: false,
        default() {
            return null;
        },
    },
    all_characters: {
        type: [Object, Array] as PropType<any>,
        required: false,
        default() {
            return {};
        },
    },
    all_upgrades: {
        type: [Object, Array] as PropType<any>,
        required: false,
        default() {
            return {};
        },
    },
});

const formInfo = ref({
    release_status: 'released',
    name: null,
    base: null,
    is_strategy: false,
    description: null,
    characters: [] as string[],
    upgrades: [] as string[],
});

const submit = () => {
    router.post(props.marker ? route('admin.markers.update', props.marker.slug) : route('admin.markers.store'), formInfo.value);
};

onMounted(() => {
    formInfo.value.name = props.marker?.name ?? null;
    formInfo.value.description = props.marker?.description ?? null;
    formInfo.value.base = Number(props.marker?.base) ?? null;
    formInfo.value.is_strategy = !!props.marker?.is_strategy;

    props.marker?.characters?.forEach((c: any) => {
        formInfo.value.characters.push(c.slug);
    });

    props.marker?.upgrades?.forEach((u: any) => {
        formInfo.value.upgrades.push(u.slug);
    });
});
</script>

<template>
    <Head title="Markers - Admin" />
    <div class="container mx-auto mt-6">
        <Card>
            <CardHeader>
                <CardTitle as="h1">Marker</CardTitle>
                <CardDescription>Create and Edit Marker Information</CardDescription>
            </CardHeader>
            <CardContent>
                <form>
                    <div class="grid w-full items-center gap-4">
                        <ReleaseStatusField v-model="formInfo.release_status" type="marker" :item="marker" />
                        <div class="flex flex-col space-y-1.5">
                            <Label for="name">Name</Label>
                            <Input id="name" v-model="formInfo.name" placeholder="Marker Name" />
                            <InputError :message="usePage().props.errors.name" />
                        </div>
                        <div class="flex flex-col space-y-1.5">
                            <Label for="description">Description</Label>
                            <Textarea id="description" v-model="formInfo.description" placeholder="Type the marker description here." />
                            <InputError :message="usePage().props.errors.description" />
                        </div>
                        <div class="flex flex-col space-y-1.5">
                            <Label for="base">Base Size</Label>
                            <Select id="base" v-model="formInfo.base">
                                <SelectTrigger>
                                    <SelectValue placeholder="Select Base Size" />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem v-for="base in props.base_sizes" :value="base.value" :key="base.value">
                                        {{ base.name }}
                                    </SelectItem>
                                </SelectContent>
                            </Select>
                            <InputError :message="usePage().props.errors.base" />
                        </div>
                        <div class="flex flex-col space-y-1.5">
                            <label class="flex cursor-pointer items-start gap-2 text-sm">
                                <input v-model="formInfo.is_strategy" type="checkbox" class="mt-1 size-4" data-testid="marker-is-strategy" />
                                <span>
                                    <span class="font-medium">Strategy marker</span>
                                    <span class="block text-muted-foreground"
                                        >Neutral to every crew, outside the limit of five of a kind, and a model may move through it but not end a
                                        move on it. The tabletop applies those rules.</span
                                    >
                                </span>
                            </label>
                        </div>
                        <div class="flex flex-col space-y-1.5">
                            <SearchableMultiselect v-model="formInfo.characters" placeholder="Linked Characters" :options="props.all_characters" />
                            <InputError :message="usePage().props.errors.characters" />
                        </div>
                        <div class="flex flex-col space-y-1.5">
                            <SearchableMultiselect v-model="formInfo.upgrades" placeholder="Linked Upgrades" :options="props.all_upgrades" />
                            <InputError :message="usePage().props.errors.upgrades" />
                        </div>
                    </div>
                </form>
            </CardContent>
            <CardFooter class="flex justify-between px-6 pb-6">
                <Button @click="router.get(route('admin.markers.index'))" variant="outline"> Cancel </Button>
                <Button @click="submit">Save</Button>
            </CardFooter>
        </Card>
    </div>
</template>
