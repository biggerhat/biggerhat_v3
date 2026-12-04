<script setup lang="ts">
import PageBanner from '@/components/PageBanner.vue';
import ReleaseStatusBadge from '@/components/ReleaseStatusBadge.vue';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import { Head, Link, router } from '@inertiajs/vue3';
import { computed, onBeforeUnmount, ref, watch } from 'vue';

interface Item {
    type: string;
    type_label: string;
    id: number;
    name: string;
    release_status: 'beta' | 'spoiler' | 'released';
    released_at: string | null;
    edit_url: string | null;
}

const props = defineProps<{
    items: Item[];
    types: Record<string, string>;
    filters: { type: string | null; status: string | null; q: string | null };
    can_withdraw: boolean;
}>();

const typeFilter = ref(props.filters.type ?? 'all');
const statusFilter = ref(props.filters.status ?? 'all');
const search = ref(props.filters.q ?? '');
const selected = ref<Set<string>>(new Set());
const withRelated = ref(true);
const busy = ref(false);

const key = (i: Item) => `${i.type}:${i.id}`;
const selectedItems = computed(() => props.items.filter((i) => selected.value.has(key(i))));
const allSelected = computed(() => props.items.length > 0 && selectedItems.value.length === props.items.length);
// Spoiler is only a step for Beta items; anything can be released.
const canSpoiler = computed(() => selectedItems.value.length > 0 && selectedItems.value.every((i) => i.release_status === 'beta'));

function applyFilters() {
    router.get(
        route('admin.release_status.index'),
        {
            type: typeFilter.value === 'all' ? undefined : typeFilter.value,
            status: statusFilter.value === 'all' ? undefined : statusFilter.value,
            q: search.value || undefined,
        },
        { preserveState: true, replace: true },
    );
}

let timer: ReturnType<typeof setTimeout>;
onBeforeUnmount(() => clearTimeout(timer));
watch([typeFilter, statusFilter], applyFilters);
watch(search, () => {
    clearTimeout(timer);
    timer = setTimeout(applyFilters, 300);
});
// New rows after a filter or a move: keep only what is still listed.
watch(
    () => props.items,
    (rows) => {
        const present = new Set(rows.map(key));
        selected.value = new Set([...selected.value].filter((k) => present.has(k)));
    },
);

function toggle(item: Item, on: boolean) {
    const next = new Set(selected.value);
    if (on) next.add(key(item));
    else next.delete(key(item));
    selected.value = next;
}

function toggleAll(on: boolean) {
    selected.value = on ? new Set(props.items.map(key)) : new Set();
}

function moveSelected(status: 'spoiler' | 'released') {
    busy.value = true;
    router.post(
        route('admin.release_status.bulk'),
        {
            status,
            with_dependencies: withRelated.value,
            items: selectedItems.value.map((i) => ({ type: i.type, id: i.id })),
        },
        {
            preserveScroll: true,
            onSuccess: () => (selected.value = new Set()),
            onFinish: () => (busy.value = false),
        },
    );
}
</script>

<template>
    <Head title="Release Status - Admin" />

    <PageBanner title="Release Status" class="mb-2">
        <template #subtitle>
            <p class="px-2 pb-2 text-sm text-muted-foreground">
                Everything that is not released yet. Beta is only seen and played by people with beta access; Spoiler is public and flagged. Content
                only moves forward.
            </p>
        </template>
    </PageBanner>

    <div class="container mx-auto mt-6 h-full">
        <div class="flex flex-wrap items-center gap-2 py-4">
            <Input v-model="search" class="max-w-xs" placeholder="Search by name" aria-label="Search by name" />
            <Select v-model="typeFilter">
                <SelectTrigger class="w-[160px]" aria-label="Type"><SelectValue placeholder="Type" /></SelectTrigger>
                <SelectContent>
                    <SelectItem value="all">All types</SelectItem>
                    <SelectItem v-for="(label, k) in types" :key="k" :value="k">{{ label }}</SelectItem>
                </SelectContent>
            </Select>
            <Select v-model="statusFilter">
                <SelectTrigger class="w-[140px]" aria-label="Status"><SelectValue placeholder="Status" /></SelectTrigger>
                <SelectContent>
                    <SelectItem value="all">Beta and Spoiler</SelectItem>
                    <SelectItem value="beta">Beta</SelectItem>
                    <SelectItem value="spoiler">Spoiler</SelectItem>
                </SelectContent>
            </Select>
            <div class="ml-auto text-sm text-muted-foreground">Total {{ items.length }}</div>
        </div>

        <div v-if="selectedItems.length" class="mb-3 flex flex-wrap items-center gap-3 rounded-md border bg-secondary/40 p-3">
            <span class="text-sm font-medium">{{ selectedItems.length }} selected</span>
            <div class="flex items-center gap-2">
                <Checkbox id="with-related" v-model="withRelated" />
                <Label for="with-related" class="text-sm font-normal"
                    >Also move what they need (a character's miniatures, abilities, actions...)</Label
                >
            </div>
            <div class="ml-auto flex gap-2">
                <Button
                    size="sm"
                    variant="outline"
                    :disabled="busy || !canSpoiler"
                    :title="canSpoiler ? '' : 'Only Beta items can move to Spoiler'"
                    @click="moveSelected('spoiler')"
                >
                    Move to Spoiler
                </Button>
                <Button size="sm" :disabled="busy" @click="moveSelected('released')">Release</Button>
            </div>
        </div>

        <div class="rounded-md border">
            <Table>
                <TableHeader>
                    <TableRow>
                        <TableHead class="w-10">
                            <Checkbox :model-value="allSelected" aria-label="Select all" @update:model-value="toggleAll(!!$event)" />
                        </TableHead>
                        <TableHead>Name</TableHead>
                        <TableHead>Type</TableHead>
                        <TableHead>Status</TableHead>
                    </TableRow>
                </TableHeader>
                <TableBody>
                    <template v-if="items.length">
                        <TableRow v-for="item in items" :key="key(item)">
                            <TableCell>
                                <Checkbox
                                    :model-value="selected.has(key(item))"
                                    :aria-label="`Select ${item.name}`"
                                    @update:model-value="toggle(item, !!$event)"
                                />
                            </TableCell>
                            <TableCell>
                                <Link v-if="item.edit_url" :href="item.edit_url" class="font-medium hover:underline">{{ item.name }}</Link>
                                <span v-else class="font-medium">{{ item.name }}</span>
                            </TableCell>
                            <TableCell>{{ item.type_label }}</TableCell>
                            <TableCell><ReleaseStatusBadge :status="item.release_status" show-released /></TableCell>
                        </TableRow>
                    </template>
                    <TableRow v-else>
                        <TableCell colspan="4" class="h-24 text-center text-muted-foreground">Nothing is waiting to be released.</TableCell>
                    </TableRow>
                </TableBody>
            </Table>
        </div>
        <p v-if="can_withdraw" class="py-4 text-xs text-muted-foreground">
            To pull a released item back to Beta, open it and use "Withdraw to Beta" (super admin, with a reason).
        </p>
    </div>
</template>
